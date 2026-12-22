<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Candidate;
use App\Entity\Photo;
use App\Entity\User;
use App\Service\Flash;
use App\Service\ViewContext;
use App\Service\Voting;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Concorso fotografico: elenco delle candidature, classifica, modalita' di voto
 * a schermo intero e proposta di una foto. Rispecchia src/routes/voting.ts con
 * le viste candidates(), top(), voter() e propose() di src/views/voting.ts.
 */
final class VotingController extends AbstractController
{
    public function __construct(
        private readonly Voting $voting,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route(
        '/{_locale}/candidates',
        name: 'app_candidates',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function candidates(Request $request, ViewContext $ctx): Response
    {
        $genre = $request->query->get('genre');
        if (!\is_string($genre) || !\in_array($genre, AppExtension::GENRES, true)) {
            $genre = null;
        }
        $page = max(1, (int) $request->query->get('page', 1));

        $rows = $this->voting->recent($page, $genre);
        $list = \array_slice($rows, 0, Voting::PAGE);

        return $this->render('page/candidates.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'list' => $list,
            'voted' => $this->voting->votedBy($ctx->user(), array_map(static fn (Candidate $c): string => $c->getId()->toRfc4122(), $list)),
            'genre' => $genre,
            'page' => $page,
            'more' => \count($rows) > Voting::PAGE,
        ]);
    }

    #[Route(
        '/{_locale}/top',
        name: 'app_top',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function top(ViewContext $ctx): Response
    {
        $rows = $this->voting->top(50);

        return $this->render('page/top.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'rows' => $rows,
            'voted' => $this->voting->votedBy($ctx->user(), array_map(static fn (array $r): string => $r['candidate']->getId()->toRfc4122(), $rows)),
        ]);
    }

    /** Modalita' di voto a schermo intero: una foto alla volta, senza ricariche. */
    #[Route(
        '/{_locale}/app/vote',
        name: 'app_vote',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function vote(Request $request, ViewContext $ctx): Response
    {
        $start = $request->query->get('start');

        /** @var User $me */
        $me = $ctx->user();

        return $this->render('page/app/vote.html.twig', [
            'remaining' => $this->voting->remainingFor($me),
            'start' => \is_string($start) ? $start : '',
        ]);
    }

    /** Scelta di una propria foto da proporre al concorso. */
    #[Route(
        '/{_locale}/app/candidates/propose',
        name: 'app_candidates_propose',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function propose(Request $request, ViewContext $ctx): Response
    {
        /** @var User $me */
        $me = $ctx->user();
        $preselect = $request->query->get('photo');

        return $this->render('page/app/candidates_propose.html.twig', [
            'grid' => 'two',
            'eligible' => $this->voting->eligiblePhotos($me),
            'mine' => $this->voting->proposedBy($me),
            'preselect' => \is_string($preselect) ? $preselect : null,
        ]);
    }

    #[Route(
        '/{_locale}/app/candidates/propose',
        name: 'app_candidates_propose_submit',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function proposeSubmit(Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $back = ['_locale' => $ctx->locale()];

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $flash->add('error', 'error.generic');

            return $this->redirectToRoute('app_candidates_propose', $back);
        }

        /** @var User $me */
        $me = $ctx->user();
        $photo = $this->findPhoto((string) $request->request->get('photo', ''));
        $consent = (bool) $request->request->get('public', false);

        if (null === $photo) {
            $error = 'vote.error.pick';
        } elseif (!$consent) {
            $error = 'vote.error.consent';
        } else {
            $error = $this->voting->propose($me, $photo);
        }

        if (null === $error) {
            $flash->add('ok', 'vote.proposed');

            return $this->redirectToRoute('app_candidates', $back);
        }

        $flash->add('error', $error);
        if (null !== $photo) {
            $back['photo'] = $photo->getId()->toRfc4122();
        }

        return $this->redirectToRoute('app_candidates_propose', $back);
    }

    #[Route(
        '/{_locale}/app/candidates/{id}/withdraw',
        name: 'app_candidates_withdraw',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function withdraw(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            throw new AccessDeniedHttpException();
        }

        /** @var User $me */
        $me = $ctx->user();
        if (!$this->voting->withdraw($me, $id)) {
            throw new AccessDeniedHttpException();
        }

        $flash->add('ok', 'vote.withdrawn');

        return $this->redirectToRoute('app_candidates_propose', ['_locale' => $ctx->locale()]);
    }

    private function findPhoto(string $id): ?Photo
    {
        if ('' === $id) {
            return null;
        }
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $photo instanceof Photo ? $photo : null;
    }
}
