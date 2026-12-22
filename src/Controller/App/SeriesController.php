<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Photo;
use App\Entity\Series as SeriesEntity;
use App\Entity\User;
use App\Service\Flash;
use App\Service\Series;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Serie di scatti: elenco, creazione, caricamento dei file, culling e
 * gestione dei singoli scatti. Rispecchia le rotte /app/series di
 * src/routes/coach.ts e le viste seriesIndex()/seriesShow() di src/views/coach.ts.
 */
#[IsGranted('ROLE_USER')]
final class SeriesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Series $series,
        private readonly Flash $flash,
    ) {
    }

    /** Elenco delle serie dell'utente e modulo di creazione. */
    #[Route(
        '/{_locale}/app/series',
        name: 'app_series',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function index(Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        if ($request->isMethod('POST')) {
            return $this->create($request, $ctx);
        }

        return $this->render('page/app/series.html.twig', [
            'grid' => 'two',
            'list' => $this->em->getRepository(SeriesEntity::class)->findBy(['user' => $me], ['createdAt' => 'DESC'], 20),
            'left' => $this->series->left($me),
            'maxPhotos' => (int) (AppExtension::FEATURES[AppExtension::planOf($me)]['series_photos'] ?? 0),
        ]);
    }

    /** Dettaglio di una serie: caricamento, culling e scatti scelti. */
    #[Route(
        '/{_locale}/app/series/{id}',
        name: 'app_series_item',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET'],
    )]
    public function show(string $id, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $s = $this->ownSeries($id, $me);
        if (null === $s) {
            throw $this->createNotFoundException();
        }

        $uploaded = $this->series->photos($s);
        $ids = array_map(static fn (array $p): string => (string) $p['photo'], $s->getResult()['picks'] ?? []);
        $moved = [] === $ids ? [] : $this->em->getRepository(Photo::class)->findBy(['id' => array_map(Uuid::fromString(...), $ids), 'user' => $me, 'series' => null]);

        // Un pick gia' spostato nel portfolio resta visibile nel risultato.
        $photos = [];
        foreach ([...$uploaded, ...$moved] as $photo) {
            $photos[$photo->getId()->toRfc4122()] = $photo;
        }

        return $this->render('page/app/series_show.html.twig', [
            'grid' => 'two',
            's' => $s,
            'photos' => $photos,
            'uploaded' => $uploaded,
            'max' => (int) (AppExtension::FEATURES[AppExtension::planOf($me)]['series_photos'] ?? 0),
        ]);
    }

    /** Culling: sceglie i migliori della serie. */
    #[Route(
        '/{_locale}/app/series/{id}/cull',
        name: 'app_series_cull',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function cull(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_series_item', ['id' => $id, '_locale' => $ctx->locale()]);
        $s = $this->ownSeries($id, $me);
        if (null === $s) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $error = $this->series->cull($s, $ctx->locale());
        if (null !== $error) {
            $this->flash->add('error', $error);
        }

        return $this->redirect($back);
    }

    /** Sposta uno scatto scelto nel portfolio. */
    #[Route(
        '/{_locale}/app/series/{id}/keep/{photo}',
        name: 'app_series_keep',
        requirements: ['_locale' => '%app.locales_regex%', 'photo' => '[0-9a-fA-F-]{36}'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function keep(string $id, string $photo, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_series_item', ['id' => $id, '_locale' => $ctx->locale()]);
        $s = $this->ownSeries($id, $me);
        if (null === $s) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $this->series->keep($s, $photo);
        $this->flash->add('success', 'series.kept');

        return $this->redirect($back);
    }

    /** Elimina una serie e le sue foto. */
    #[Route(
        '/{_locale}/app/series/{id}/delete',
        name: 'app_series_delete',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function delete(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $s = $this->ownSeries($id, $me);
        if (null === $s) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($this->generateUrl('app_series', ['_locale' => $ctx->locale()]));
        }

        $this->series->destroy($s);
        $this->flash->add('success', 'series.deleted');

        return $this->redirect($this->generateUrl('app_series', ['_locale' => $ctx->locale()]));
    }

    private function create(Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_series', ['_locale' => $ctx->locale()]);
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $result = $this->series->create(
            $me,
            (string) $request->request->get('title', ''),
            (string) $request->request->get('genre', ''),
            $ctx->locale(),
        );
        if (\is_string($result)) {
            $this->flash->add('error', $result);

            return $this->redirect($back);
        }

        return $this->redirect($this->generateUrl('app_series_item', ['id' => $result->getId()->toRfc4122(), '_locale' => $ctx->locale()]));
    }

    private function ownSeries(string $id, User $me): ?SeriesEntity
    {
        try {
            $s = $this->em->find(SeriesEntity::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $s instanceof SeriesEntity && $s->getUser()->getId()->equals($me->getId()) ? $s : null;
    }
}
