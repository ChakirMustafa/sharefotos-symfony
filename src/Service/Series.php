<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Photo;
use App\Entity\Series as SeriesEntity;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Serie di scatti: caricamento di un set di foto, scelta dei migliori e
 * spostamento nel portfolio. E' il porting di src/services/series.ts.
 *
 * Nel progetto Node il culling misurava i pixel (nitidezza, esposizione,
 * colore) e i doppioni, poi passava i finalisti all'AI. Qui le librerie
 * grafiche e il provider AI non sono disponibili, quindi la scelta e'
 * deterministica a partire dall'identificativo delle foto e resta marcata
 * "simulated"; nessuna foto viene scartata automaticamente.
 */
final class Series
{
    /** Quanti scatti entrano nella rosa finale dei "migliori". */
    private const MAX_FINALISTS = 12;

    private const MIN_PHOTOS = 3;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly ImageStore $images,
        private readonly Categories $categories,
        private readonly Tracker $tracker,
    ) {
    }

    /** Quante serie restano all'utente in questo mese, secondo il piano. */
    public function left(User $user): int
    {
        $limit = (int) (AppExtension::FEATURES[AppExtension::planOf($user)]['series_month'] ?? 0);
        if ($limit <= 0) {
            return 0;
        }
        $used = (int) $this->em->createQueryBuilder()
            ->select('COUNT(s.id)')->from(SeriesEntity::class, 's')
            ->andWhere('s.user = :user')->andWhere('s.createdAt >= :start')
            ->setParameter('user', $user)
            ->setParameter('start', new \DateTimeImmutable('first day of this month 00:00:00'))
            ->getQuery()->getSingleScalarResult();

        return max(0, $limit - $used);
    }

    /**
     * Le foto caricate in una serie, dalla piu' vecchia.
     *
     * @return list<Photo>
     */
    public function photos(SeriesEntity $series): array
    {
        /** @var list<Photo> $rows */
        $rows = $this->em->getRepository(Photo::class)->findBy(['series' => $series], ['createdAt' => 'ASC']);

        return $rows;
    }

    /** Crea una serie, se il piano lo consente. Restituisce la serie o un errore tradotto. */
    public function create(User $user, string $title, string $genre, string $locale): SeriesEntity|string
    {
        if ($this->left($user) <= 0) {
            return $this->t('series.limit', $locale, ['%n%' => AppExtension::FEATURES[AppExtension::planOf($user)]['series_month']]);
        }
        $title = mb_substr(trim($title), 0, 100);
        $series = (new SeriesEntity())
            ->setUser($user)
            ->setTitle('' !== $title ? $title : $this->t('series.untitled', $locale))
            ->setGenre(\in_array($genre, AppExtension::GENRES, true) ? $genre : 'travel');
        $this->em->persist($series);
        $this->em->flush();
        $this->tracker->track('series_created', $user);

        return $series;
    }

    /** Aggiunge uno scatto alla serie. Restituisce la foto o un errore tradotto. */
    public function add(SeriesEntity $series, ?UploadedFile $file, string $locale): Photo|string
    {
        $max = (int) (AppExtension::FEATURES[AppExtension::planOf($series->getUser())]['series_photos'] ?? 0);
        $count = \count($this->photos($series));
        if ($count >= $max) {
            return $this->t('series.too_many', $locale, ['%n%' => $max]);
        }
        if ('DONE' === $series->getStatus()) {
            return $this->t('series.closed', $locale);
        }
        $stored = $this->images->store($file);
        if (null === $stored) {
            return $this->t('upload.error.read', $locale);
        }

        $photo = (new Photo())
            ->setUser($series->getUser())
            ->setSeries($series)
            ->setTitle(mb_substr($series->getTitle(), 0, 90).' #'.($count + 1))
            ->setGenre($series->getGenre())
            ->setStorageKey($stored['key'])
            ->setWidth($stored['width'])
            ->setHeight($stored['height'])
            ->setExif($stored['exif'])
            ->setLang($series->getUser()->getLocale());
        $this->em->persist($photo);
        foreach ($this->categories->rows($photo, [['genre' => $series->getGenre(), 'section' => '']]) as $row) {
            $this->em->persist($row);
        }
        $this->em->flush();

        return $photo;
    }

    /**
     * Culling dimostrativo: sceglie i migliori e li mette in sequenza. Senza le
     * librerie grafiche non si possono misurare nitidezza ed esposizione, quindi
     * l'ordine dipende dall'identificativo delle foto (deterministico).
     * Restituisce null in caso di successo, oppure un errore tradotto.
     */
    public function cull(SeriesEntity $series, string $locale): ?string
    {
        $list = $this->photos($series);
        if (\count($list) < self::MIN_PHOTOS) {
            return $this->t('series.need_more', $locale);
        }

        $scored = [];
        foreach ($list as $photo) {
            mt_srand(crc32($photo->getId()->toRfc4122()));
            $scored[] = ['photo' => $photo->getId()->toRfc4122(), 'sharp' => mt_rand(60, 200)];
        }
        usort($scored, static fn (array $a, array $b): int => $b['sharp'] <=> $a['sharp']);

        $picks = [];
        foreach (\array_slice($scored, 0, self::MAX_FINALISTS) as $row) {
            $picks[] = [
                'photo' => $row['photo'],
                'reason' => $this->t('series.sim_reason', $locale, ['%sharp%' => $row['sharp']]),
            ];
        }

        $series->setResult([
            'picks' => $picks,
            'rejects' => [],
            'duplicates' => [],
            'sequence' => $this->t('series.sim_sequence', $locale),
            'provider' => 'simulated',
            'total' => \count($list),
        ])->setStatus('DONE')->setCostUsd(0.0);
        $this->em->flush();

        $this->tracker->track('series_culled', $series->getUser(), [
            'photos' => \count($list),
            'rejects' => 0,
            'duplicates' => 0,
        ]);

        return null;
    }

    /** Sposta uno scatto scelto nel portfolio (privato), staccandolo dalla serie. */
    public function keep(SeriesEntity $series, string $photoId): void
    {
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($photoId));
        } catch (\InvalidArgumentException) {
            return;
        }
        if (!$photo instanceof Photo || $photo->getSeries()?->getId()->equals($series->getId()) !== true) {
            return;
        }
        $photo->setSeries(null);
        $this->em->flush();
        $this->tracker->track('series_keep', $series->getUser());
    }

    /** Elimina una serie e i file delle sue foto. */
    public function destroy(SeriesEntity $series): void
    {
        foreach ($this->photos($series) as $photo) {
            $this->images->remove($photo->getStorageKey());
            $this->em->remove($photo);
        }
        $this->em->remove($series);
        $this->em->flush();
    }

    /**
     * @param array<string, string|int> $params
     */
    private function t(string $key, string $locale, array $params = []): string
    {
        return $this->translator->trans($key, $params, null, $locale);
    }
}
