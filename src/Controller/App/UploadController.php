<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Photo;
use App\Entity\User;
use App\Service\Categories;
use App\Service\Flash;
use App\Service\ImageStore;
use App\Service\Light;
use App\Service\Notifier;
use App\Service\Places;
use App\Service\Tracker;
use App\Service\Usage;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use IntlDateFormatter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Caricamento di una fotografia: modulo, quota settimanale, salvataggio
 * dell'immagine e delle categorie. Rispecchia GET/POST /upload di
 * src/routes/app.ts e upload()/uploadLimit() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class UploadController extends AbstractController
{
    private const MAX_TITLE = 100;
    private const MAX_DESCRIPTION = 2000;
    private const MAX_PLACE = 80;
    private const VISIBILITIES = ['PUBLIC', 'PRIVATE'];

    /** Piano che sblocca piu' caricamenti settimanali. */
    private const NEXT_PLAN = ['FREE' => 'PLUS', 'PLUS' => 'PRO', 'PRO' => null];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Categories $categories,
        private readonly ImageStore $images,
        private readonly Usage $usage,
        private readonly Light $light,
        private readonly Tracker $tracker,
        private readonly Notifier $notifier,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/app/upload',
        name: 'app_upload',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function upload(Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $request->isMethod('POST')
            ? $this->store($request, $me, $ctx)
            : $this->form($me, $ctx);
    }

    /** Modulo di caricamento, con la quota settimanale e l'eventuale limite. */
    private function form(User $me, ViewContext $ctx, array $values = [], ?string $error = null, int $status = 200): Response
    {
        $values += [
            'title' => '',
            'categories' => [],
            'description' => '',
            'visibility' => 'PUBLIC',
            'license' => 'ARR',
            'watermark' => false,
            'geo' => 'off',
            'place' => '',
        ];
        $quota = $this->usage->uploadsThisWeek($me);

        $response = new Response();
        $response->setStatusCode($status);

        return $this->render('page/app/upload.html.twig', [
            'grid' => 'two',
            'form' => $values,
            'error' => $error,
            'quota' => $quota,
            'limit' => 0 === $quota['remaining'],
            'next_plan' => self::NEXT_PLAN[AppExtension::planOf($me)],
            'when' => null !== $quota['next'] ? $this->dateTime($quota['next'], $ctx->locale()) : '',
            'extra_cost' => Light::EXTRA_COST,
            'analyze_remaining' => $this->usage->thisMonth($me)['remaining'],
        ], $response);
    }

    private function store(Request $request, User $me, ViewContext $ctx): Response
    {
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_upload');
        }

        $quota = $this->usage->uploadsThisWeek($me);
        $values = $this->submitted($request);
        if (0 === $quota['remaining']) {
            return $this->form($me, $ctx, $values, null, 403);
        }

        $picked = $this->categories->clean($values['categories'], $this->categoryLimit($me));
        $error = mb_strlen($values['title']) < 2 || mb_strlen($values['title']) > self::MAX_TITLE
            ? 'upload.error.title'
            : ([] === $picked ? 'upload.error.genre' : null);

        $file = $request->files->get('file');
        $stored = null;
        if (null === $error) {
            if (null === $file) {
                $error = 'upload.error.file';
            } elseif (!$this->images->acceptable($file)) {
                $error = 'upload.error.type';
            } else {
                $stored = $this->images->store($file);
                if (null === $stored) {
                    $error = 'upload.error.read';
                }
            }
        }
        if (null !== $error || null === $stored) {
            return $this->form($me, $ctx, $values, $error ?? 'upload.error.read', 422);
        }

        // Senza l'estensione exif di PHP le coordinate non si possono leggere.
        $gps = 'off' === $values['geo'] ? null : $this->images->readGps($file);
        $geo = Places::data($values['geo'], $gps, $values['place']);

        $photo = (new Photo())
            ->setUser($me)
            ->setTitle($values['title'])
            // La prima categoria viene rispecchiata nelle colonne storiche
            ->setGenre($picked[0]['genre'])
            ->setSection('' === $picked[0]['section'] ? null : $picked[0]['section'])
            ->setDescription('' === $values['description'] ? null : mb_substr($values['description'], 0, self::MAX_DESCRIPTION))
            ->setVisibility($values['visibility'])
            ->setStorageKey($stored['key'])
            ->setWidth($stored['width'])
            ->setHeight($stored['height'])
            ->setExif($stored['exif'])
            ->setLang($ctx->locale())
            ->setLicense($values['license'])
            ->setWatermark($values['watermark'])
            ->setLat($geo['lat'])
            ->setLng($geo['lng'])
            ->setGeoExact($geo['geoExact'])
            ->setPlace($geo['place']);
        $this->em->persist($photo);
        foreach ($this->categories->rows($photo, $picked) as $row) {
            $this->em->persist($row);
        }
        $this->em->flush();

        if ('off' !== $values['geo'] && null === $gps) {
            $this->flash->add('error', 'place.no_gps');
        }

        // Oltre il limite settimanale si consuma il post extra che scade prima
        $extra = $quota['useExtra'] && $this->light->useExtra($me, $photo);
        $this->tracker->track('photo_upload', $me, [
            'genre' => $photo->getGenre(),
            'visibility' => $photo->getVisibility(),
            'extra' => $extra,
        ]);

        if ('PUBLIC' === $values['visibility']) {
            $this->notifier->notifyNetwork($me, $photo);
            $gained = $this->light->reward($me, 'post', Light::ymd())['gained'];
            if ($gained > 0) {
                $this->flash->add('light', (string) $gained);
            }
        }

        return $this->redirectToRoute('app_photo_edit', ['id' => $photo->getId()->toRfc4122()]);
    }

    /**
     * Valori del modulo come sono stati inviati, per ripresentarli in caso di
     * errore senza perdere la selezione delle categorie.
     *
     * @return array{title: string, categories: list<string>, description: string, visibility: string, license: string, watermark: bool, geo: string, place: string}
     */
    private function submitted(Request $request): array
    {
        $raw = $request->request->all('categories');
        $categories = array_values(array_filter($raw, static fn (mixed $c): bool => \is_string($c) && '' !== $c));
        $visibility = (string) $request->request->get('visibility', 'PRIVATE');
        $license = (string) $request->request->get('license', 'ARR');

        return [
            'title' => trim((string) $request->request->get('title', '')),
            'categories' => $categories,
            'description' => trim((string) $request->request->get('description', '')),
            'visibility' => \in_array($visibility, self::VISIBILITIES, true) ? $visibility : 'PRIVATE',
            'license' => \in_array($license, AppExtension::LICENSES, true) ? $license : 'ARR',
            'watermark' => null !== $request->request->get('watermark'),
            'geo' => Places::mode($request->request->get('geo')),
            'place' => mb_substr(trim((string) $request->request->get('place', '')), 0, self::MAX_PLACE),
        ];
    }

    private function categoryLimit(User $me): int
    {
        return (int) (AppExtension::FEATURES[AppExtension::planOf($me)]['categories'] ?? 1);
    }

    /** Data e ora del prossimo posto libero, nella lingua corrente. */
    private function dateTime(\DateTimeInterface $date, string $locale): string
    {
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::SHORT, null, null, 'EEEE d MMMM HH:mm');

        return (string) $formatter->format($date);
    }
}
