<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\SupportTicket;
use App\Entity\User;
use App\Service\Attachments;
use App\Service\Flash;
use App\Service\Support;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Le richieste di assistenza dell'utente autenticato: elenco, conversazione,
 * risposta e chiusura. Rispecchia supportAppRoutes di src/routes/support.ts.
 */
#[IsGranted('ROLE_USER')]
final class SupportAppController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const TICKET_ID = ['id' => '[a-f0-9-]{36}'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Support $support,
        private readonly Attachments $attachments,
    ) {
    }

    /** Elenco delle proprie richieste, dalla piu' recente. */
    #[Route(
        '/{_locale}/app/support',
        name: 'app_support_app',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $me = $this->user($ctx);

        /** @var list<SupportTicket> $tickets */
        $tickets = $this->em->getRepository(SupportTicket::class)
            ->findBy(['user' => $me], ['updatedAt' => 'DESC']);

        return $this->render('page/app/support.html.twig', ['grid' => 'two', 'tickets' => $tickets]);
    }

    /** Una richiesta con la sua conversazione, vista dal richiedente. */
    #[Route(
        '/{_locale}/app/support/{id}',
        name: 'app_support_ticket',
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function ticket(string $id, ViewContext $ctx): Response
    {
        $ticket = $this->owned($id, $this->user($ctx));

        return $this->render('page/support_guest.html.twig', [
            'layout' => 'layout/app.html.twig',
            'grid' => 'two',
            'ticket' => $ticket,
            'messages' => $this->support->messages($ticket),
            'base' => $this->generateUrl('app_support_ticket', ['id' => $ticket->getId()->toRfc4122(), '_locale' => $ctx->locale()]),
            'token' => '',
        ]);
    }

    /** Risposta dell'utente: la richiesta torna in attesa del team. */
    #[Route(
        '/{_locale}/app/support/{id}/reply',
        name: 'app_support_reply',
        methods: ['POST'],
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function reply(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $me = $this->user($ctx);
        $ticket = $this->owned($id, $me);
        $back = $this->redirectToRoute('app_support_ticket', ['id' => $ticket->getId()->toRfc4122(), '_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $body = trim((string) $request->request->get('body', ''));
        $file = $request->files->get('file');
        $file = $file instanceof UploadedFile ? $file : null;
        if (mb_strlen($body) < 2 || $this->attachments->tooBig($file)) {
            $flash->add('error', 'support.error.body');

            return $back;
        }

        $this->support->answer($ticket, $me, $body, $file);
        $flash->add('success', 'support.answered');

        return $back;
    }

    /** L'utente segnala che il problema e' risolto. */
    #[Route(
        '/{_locale}/app/support/{id}/close',
        name: 'app_support_close',
        methods: ['POST'],
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function close(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $ticket = $this->owned($id, $this->user($ctx));
        if ($this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $this->support->setStatus($ticket, 'CLOSED');
            $flash->add('success', 'support.closed');
        }

        return $this->redirectToRoute('app_support_ticket', ['id' => $ticket->getId()->toRfc4122(), '_locale' => $ctx->locale()]);
    }

    /** Una richiesta che appartiene all'utente, altrimenti 404. */
    private function owned(string $id, User $me): SupportTicket
    {
        try {
            $ticket = $this->em->find(SupportTicket::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $ticket = null;
        }
        if (!$ticket instanceof SupportTicket || null === $ticket->getUser() || !$ticket->getUser()->getId()->equals($me->getId())) {
            throw new NotFoundHttpException();
        }

        return $ticket;
    }

    private function user(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }
}
