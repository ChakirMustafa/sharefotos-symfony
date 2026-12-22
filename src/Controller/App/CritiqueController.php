<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\CritiqueRequest;
use App\Entity\Photo;
use App\Entity\User;
use App\Service\Critiques;
use App\Service\Flash;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Critiche tra pari: la bacheca delle richieste, la scrittura di una critica e
 * la valutazione di quelle ricevute. Rispecchia critiqueRoutes di
 * src/routes/critique.ts.
 */
#[IsGranted('ROLE_USER')]
final class CritiqueController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const REQUEST_ID = ['id' => '[a-f0-9-]{36}'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Critiques $critiques,
    ) {
    }

    /** Bacheca: coda, proprie richieste, critiche ricevute e saldo crediti. */
    #[Route(
        '/{_locale}/app/critique',
        name: 'app_critique',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function hub(ViewContext $ctx): Response
    {
        $me = $this->user($ctx);

        return $this->render('page/app/critique.html.twig', [
            'grid' => 'two',
            'queue' => $this->critiques->queue($me),
            'mine' => $this->critiques->myRequests($me),
            'received' => $this->critiques->received($me),
            'cost' => $this->critiques->cost($me),
            'my_photos' => $this->critiques->myPhotos($me),
        ]);
    }

    /** Richiede una critica per una propria foto. */
    #[Route(
        '/{_locale}/app/critique/request',
        name: 'app_critique_request',
        methods: ['POST'],
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function request(Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $me = $this->user($ctx);
        $back = $this->redirectToRoute('app_critique', ['_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $photo = $this->ownedPhoto((string) $request->request->get('photo', ''), $me);
        if (null === $photo) {
            $flash->add('error', 'error.photo_not_found');

            return $back;
        }

        $question = $request->request->get('question');
        $error = $this->critiques->request($me, $photo, \is_string($question) ? $question : null);
        $flash->add($error ?? 'success', $error ?? 'critique.requested');

        return $back;
    }

    /** Modulo di scrittura di una critica a una richiesta aperta. */
    #[Route(
        '/{_locale}/app/critique/{id}',
        name: 'app_critique_write',
        methods: ['GET'],
        requirements: self::LOCALE + self::REQUEST_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function write(string $id, ViewContext $ctx): Response
    {
        return $this->render('page/app/critique_write.html.twig', [
            'grid' => 'two',
            'req' => $this->openRequest($id),
            'form' => ['works' => '', 'tryNext' => ''],
            'error' => null,
            'min' => Critiques::MIN_LENGTH,
        ]);
    }

    /** Invia una critica: guadagna un credito e chiude la richiesta se completa. */
    #[Route(
        '/{_locale}/app/critique/{id}',
        name: 'app_critique_submit',
        methods: ['POST'],
        requirements: self::LOCALE + self::REQUEST_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function submit(string $id, Request $request, ViewContext $ctx, Flash $flash): Response
    {
        $me = $this->user($ctx);
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_critique', ['_locale' => $ctx->locale()]);
        }

        $works = (string) $request->request->get('works', '');
        $tryNext = (string) $request->request->get('tryNext', '');
        $error = $this->critiques->submit($me, $id, $works, $tryNext, $ctx->locale(), $request->request->getBoolean('ai'));

        if (null === $error) {
            $flash->add('success', 'critique.thanks');

            return $this->redirectToRoute('app_critique', ['_locale' => $ctx->locale()]);
        }

        return $this->render(
            'page/app/critique_write.html.twig',
            [
                'req' => $this->openRequest($id),
                'form' => ['works' => $works, 'tryNext' => $tryNext],
                'error' => $error,
                'min' => Critiques::MIN_LENGTH,
            ],
            new Response(null, 422),
        );
    }

    /** Valuta una critica ricevuta come utile o meno. */
    #[Route(
        '/{_locale}/app/critique/{id}/rate',
        name: 'app_critique_rate',
        methods: ['POST'],
        requirements: self::LOCALE + self::REQUEST_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function rate(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->user($ctx);
        if ($this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $this->critiques->rate($me, $id, $request->request->getBoolean('helpful'));
        }

        return $this->redirectToRoute('app_critique', ['_locale' => $ctx->locale()]);
    }

    /** La richiesta indicata, o 404 se non esiste. */
    private function openRequest(string $id): CritiqueRequest
    {
        $request = $this->critiques->findRequest($id);
        if (!$request instanceof CritiqueRequest) {
            throw new NotFoundHttpException();
        }

        return $request;
    }

    /** La foto indicata, solo se appartiene all'utente. */
    private function ownedPhoto(string $id, User $me): ?Photo
    {
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $photo instanceof Photo && $photo->getUser()->getId()->equals($me->getId()) ? $photo : null;
    }

    private function user(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }
}
