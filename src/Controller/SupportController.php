<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\SupportMessage;
use App\Entity\SupportTicket;
use App\Service\Attachments;
use App\Service\Flash;
use App\Service\Support;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * La pagina di assistenza aperta a tutti: aiuto, modulo di contatto e, per gli
 * ospiti, il collegamento segreto con cui seguono la propria richiesta.
 * Rispecchia supportSiteRoutes di src/routes/support.ts.
 */
final class SupportController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Support $support,
        private readonly Attachments $attachments,
    ) {
    }

    /** Aiuto e modulo; gli utenti autenticati non ripetono nome ed e-mail. */
    #[Route(
        '/{_locale}/support',
        name: 'app_support',
        methods: ['GET', 'POST'],
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function contact(Request $request, ViewContext $ctx, Flash $flash): Response
    {
        $user = $ctx->user();

        if ($request->isMethod('POST')) {
            $result = $this->submit($request, $ctx, $flash);
            if (null !== $result) {
                return $result;
            }
        }

        return $this->render('page/support.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'error' => null,
            'mine' => $this->support->openCount($user),
            'values' => ['page' => (string) $request->query->get('from', '')],
        ]);
    }

    /** La richiesta come la vede l'ospite che ha il collegamento segreto. */
    #[Route(
        '/{_locale}/support/t/{token}',
        name: 'app_support_guest',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function guest(string $token, ViewContext $ctx): Response
    {
        $ticket = $this->byToken($token);

        return $this->render('page/support_guest.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'ticket' => $ticket,
            'messages' => $this->support->messages($ticket),
            'base' => $this->generateUrl('app_support_guest', ['token' => $ticket->getToken(), '_locale' => $ctx->locale()]),
            'token' => $ticket->getToken(),
        ]);
    }

    /** Risposta dell'ospite: riporta la richiesta in attesa del team. */
    #[Route(
        '/{_locale}/support/t/{token}/reply',
        name: 'app_support_guest_reply',
        methods: ['POST'],
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function guestReply(string $token, Request $request): RedirectResponse
    {
        $ticket = $this->byToken($token);
        $back = $this->redirectToRoute('app_support_guest', [
            'token' => $ticket->getToken(),
            '_locale' => $request->getLocale(),
        ]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $message = trim((string) $request->request->get('body', ''));
        $file = $request->files->get('file');
        $file = $file instanceof UploadedFile ? $file : null;

        if (mb_strlen($message) >= 2 && !$this->attachments->tooBig($file)) {
            $this->support->answer($ticket, null, $message, $file);
        }

        return $back;
    }

    /** L'ospite segnala che il problema e' risolto. */
    #[Route(
        '/{_locale}/support/t/{token}/close',
        name: 'app_support_guest_close',
        methods: ['POST'],
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function guestClose(string $token, Request $request): RedirectResponse
    {
        $ticket = $this->byToken($token);
        if ($this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $this->support->setStatus($ticket, 'CLOSED');
        }

        return $this->redirectToRoute('app_support_guest', [
            'token' => $ticket->getToken(),
            '_locale' => $request->getLocale(),
        ]);
    }

    /**
     * Allegato di un messaggio: lo vedono il team, il proprietario autenticato
     * e chi possiede il collegamento segreto; le note interne solo il team.
     */
    #[Route(
        '/{_locale}/support/files/{id}',
        name: 'app_support_file',
        requirements: self::LOCALE + ['id' => '[a-f0-9-]{36}'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function attachment(string $id, Request $request, ViewContext $ctx): Response
    {
        try {
            $message = $this->em->find(SupportMessage::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $message = null;
        }
        if (!$message instanceof SupportMessage) {
            throw new NotFoundHttpException();
        }

        $ticket = $message->getTicket();
        $user = $ctx->user();
        $admin = null !== $user && 'ADMIN' === $user->getRole();
        $owner = null !== $user && null !== $ticket->getUser() && $ticket->getUser()->getId()->equals($user->getId());
        $guest = (string) $request->query->get('t', '') === $ticket->getToken();

        $attachment = $message->getAttachment();
        $allowed = null !== $attachment
            && ($admin || $owner || $guest)
            && (!$message->isInternal() || $admin);
        if (!$allowed) {
            throw new NotFoundHttpException();
        }

        $path = $this->attachments->resolve($attachment);
        if (null === $path) {
            throw new NotFoundHttpException();
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Cache-Control', 'private, max-age=600');
        $response->headers->set('Content-Type', $this->attachments->contentType($attachment));
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE);

        return $response;
    }

    /**
     * Convalida e apre una richiesta; restituisce una risposta solo quando il
     * modulo va ripresentato con un errore, altrimenti prosegue.
     */
    private function submit(Request $request, ViewContext $ctx, Flash $flash): ?Response
    {
        $user = $ctx->user();
        $values = [
            'name' => (string) $request->request->get('name', ''),
            'email' => (string) $request->request->get('email', ''),
            'category' => (string) $request->request->get('category', 'other'),
            'subject' => (string) $request->request->get('subject', ''),
            'body' => (string) $request->request->get('body', ''),
            'page' => (string) $request->request->get('page', ''),
        ];

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_support', ['_locale' => $ctx->locale()]);
        }

        // I robot riempiono il campo nascosto: stessa risposta, nessun ticket
        if ('' !== trim((string) $request->request->get('website', ''))) {
            return $this->redirectToRoute('app_support', ['_locale' => $ctx->locale()]);
        }

        $file = $request->files->get('file');
        $file = $file instanceof UploadedFile ? $file : null;
        $category = \in_array($values['category'], Support::CATEGORIES, true) ? $values['category'] : 'other';
        $email = mb_strtolower(trim($values['email']));

        $error = match (true) {
            null === $user && mb_strlen(trim($values['name'])) < 2 => 'register.error.name',
            null === $user && !filter_var($email, \FILTER_VALIDATE_EMAIL) => 'flash.email_invalid',
            mb_strlen($values['subject']) < 4 => 'support.error.subject',
            mb_strlen($values['body']) < 10 => 'support.error.body',
            $this->attachments->tooBig($file),
            null !== $file && !$this->attachments->accepts($file) => 'upload.error.file',
            default => null,
        };

        if (null !== $error) {
            return $this->render('page/support.html.twig', [
                'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
                'grid' => 'two',
                'error' => $error,
                'mine' => $this->support->openCount($user),
                'values' => $values,
            ], new Response('', 422));
        }

        $ticket = $this->support->open(
            user: $user,
            name: trim($values['name']),
            email: '' !== $email ? $email : (string) $user?->getEmail(),
            category: $category,
            subject: $values['subject'],
            body: $values['body'],
            file: $file,
            locale: $ctx->locale(),
            context: $this->context($request, $values['page']),
        );

        if (null !== $user) {
            $flash->add('success', 'support.sent', ['%n%' => $ticket->getNumber()]);

            return $this->redirect('/'.$ctx->locale().'/app/support/'.$ticket->getId());
        }

        return $this->render('page/guest_sent.html.twig', [
            'layout' => 'layout/site.html.twig',
            'grid' => 'two',
            'ticket' => $ticket,
        ]);
    }

    /**
     * Situazione del browser, cosi' nessuno deve chiederla all'utente.
     *
     * @return array<string, string>
     */
    private function context(Request $request, string $page): array
    {
        $agent = mb_substr((string) $request->headers->get('user-agent', ''), 0, 300);
        $language = explode(',', (string) $request->headers->get('accept-language', ''))[0] ?? '';
        $screen = (string) $request->request->get('screen', '');
        $timezone = (string) $request->request->get('timezone', '');

        return array_filter([
            'page' => $request->isMethod('POST') && '' !== $page && str_starts_with($page, '/') ? $page : null,
            'browser' => $this->support->browserOf($agent),
            'agent' => $agent,
            'language' => mb_substr($language, 0, 20),
            'screen' => 1 === preg_match('/^\d{2,5}x\d{2,5}$/', $screen) ? $screen : null,
            'timezone' => '' !== $timezone ? $timezone : null,
        ], static fn (?string $v): bool => null !== $v && '' !== $v);
    }

    private function byToken(string $token): SupportTicket
    {
        $ticket = $this->em->getRepository(SupportTicket::class)->findOneBy(['token' => $token]);
        if (!$ticket instanceof SupportTicket) {
            throw new NotFoundHttpException();
        }

        return $ticket;
    }
}
