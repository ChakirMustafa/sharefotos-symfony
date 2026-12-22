<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Challenge;
use App\Entity\ChallengeEntry;
use App\Entity\Photo;
use App\Entity\User;
use App\Repository\ChallengeRepository;
use App\Repository\PhotoRepository;
use App\Service\Feed\FeedBuilder;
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
 * Sfide fotografiche settimanali: archivio, dettaglio e partecipazione.
 * Rispecchia `GET /challenges`, `GET /challenges/:slug` e
 * `POST /challenges/:slug/enter` di src/routes/site.ts (viste challenges() e
 * challenge() di src/views/site.ts).
 */
final class ChallengeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ChallengeRepository $challenges,
        private readonly PhotoRepository $photos,
        private readonly FeedBuilder $feed,
    ) {
    }

    #[Route(
        '/{_locale}/challenges',
        name: 'app_challenges',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        return $this->render('page/challenges.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'rows' => $this->challenges->allWithCounts(),
        ]);
    }

    /** Le sfide viste dall'area autenticata: in corso, prossima e le proprie. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/challenges',
        name: 'app_challenges_app',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function appIndex(ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        /** @var list<ChallengeEntry> $mine */
        $mine = $this->em->getRepository(ChallengeEntry::class)
            ->findBy(['user' => $me], ['createdAt' => 'DESC'], 50);

        return $this->render('page/app/challenges.html.twig', [
            'grid' => 'two',
            'active' => $this->challenges->active(),
            'next' => $this->challenges->next(),
            'mine' => $mine,
        ]);
    }

    #[Route(
        '/{_locale}/challenges/{slug}',
        name: 'app_challenge',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function show(string $slug, ViewContext $ctx): Response
    {
        $challenge = $this->challenges->findBySlug($slug);
        if (null === $challenge) {
            throw new NotFoundHttpException();
        }

        $me = $ctx->user();
        /** @var list<ChallengeEntry> $entries */
        $entries = $this->em->getRepository(ChallengeEntry::class)
            ->findBy(['challenge' => $challenge], ['createdAt' => 'DESC']);

        // La galleria mostra le foto presentate, ordinate per gradimento.
        $ids = array_map(static fn (ChallengeEntry $e): string => $e->getPhoto()->getId()->toRfc4122(), $entries);
        $items = $this->feed->build($this->photos->byIds($ids, 100), $me);
        usort($items, static fn ($a, $b): int => $b->likes <=> $a->likes);

        $mine = null;
        if (null !== $me) {
            foreach ($entries as $entry) {
                if ($entry->getUser()->getId()->equals($me->getId())) {
                    $mine = $entry->getPhoto()->getId()->toRfc4122();
                    break;
                }
            }
        }

        return $this->render('page/challenge.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'ch' => $challenge,
            'gallery' => $items,
            'myPhotos' => null === $me ? [] : $this->photos->own($me),
            'mine' => $mine,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/challenges/{slug}/enter',
        name: 'app_challenge_enter',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function enter(string $slug, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $challenge = $this->challenges->findBySlug($slug);
        if (null === $challenge) {
            throw new NotFoundHttpException();
        }

        $back = $this->generateUrl('app_challenge', ['slug' => $slug, '_locale' => $ctx->locale()]);
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        /** @var User $me */
        $me = $ctx->user();
        $photo = $this->ownPhoto((string) $request->request->get('photo', ''), $me);
        $consent = null !== $request->request->get('public');

        if ('open' !== $this->status($challenge)) {
            $flash->add('error', 'challenge.error.closed');
        } elseif (null === $photo) {
            $flash->add('error', 'challenge.error.photo');
        } elseif (!$consent) {
            $flash->add('error', 'challenge.error.public');
        } else {
            // Il consenso esplicito nel modulo rende pubblica la foto presentata.
            $photo->setVisibility('PUBLIC');
            $entry = $this->em->getRepository(ChallengeEntry::class)
                ->findOneBy(['challenge' => $challenge, 'user' => $me]);
            if (null === $entry) {
                $entry = (new ChallengeEntry())->setChallenge($challenge)->setUser($me);
                $this->em->persist($entry);
            }
            $entry->setPhoto($photo);
            $this->em->flush();
            $flash->add('ok', 'challenge.entered');
        }

        return $this->redirect($back);
    }

    /** La foto indicata, solo quando appartiene davvero all'utente corrente. */
    private function ownPhoto(string $id, User $me): ?Photo
    {
        if ('' === $id) {
            return null;
        }
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $photo instanceof Photo && $photo->getUser()->getId()->equals($me->getId()) ? $photo : null;
    }

    /** Stato della sfida rispetto all'istante corrente: open, upcoming o closed. */
    private function status(Challenge $challenge): string
    {
        $now = new \DateTimeImmutable();
        if ($challenge->getStartsAt() > $now) {
            return 'upcoming';
        }
        if ($challenge->getEndsAt() < $now) {
            return 'closed';
        }

        return 'open';
    }
}
