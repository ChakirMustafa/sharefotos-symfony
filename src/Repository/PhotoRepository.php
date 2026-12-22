<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Photo;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Interrogazioni sulle fotografie pubbliche: feed, ricerca, profili.
 * Rispecchia i filtri di src/services/photos.ts del progetto Node.
 *
 * @extends ServiceEntityRepository<Photo>
 */
final class PhotoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Photo::class);
    }

    /**
     * Foto pubbliche filtrate per categoria, autore, ricerca e ordinamento.
     *
     * @return list<Photo>
     */
    public function publicFeed(
        ?string $genre = null,
        ?string $section = null,
        ?string $userId = null,
        ?string $followingOf = null,
        ?string $q = null,
        string $order = 'recent',
        int $limit = 48,
        int $offset = 0,
    ): array {
        $qb = $this->baseQuery();

        if (null !== $genre) {
            $where = 'c.genre = :genre';
            $qb->setParameter('genre', $genre);
            if (null !== $section && '' !== $section) {
                $where .= ' AND (c.section = :section OR c.section LIKE :sectionPrefix)';
                $qb->setParameter('section', $section)->setParameter('sectionPrefix', $section.'.%');
            }
            $qb->andWhere(sprintf('EXISTS (SELECT 1 FROM App\Entity\PhotoCategory c WHERE c.photo = p AND %s)', $where));
        }

        if (null !== $userId) {
            $qb->andWhere('u.id = :uid')->setParameter('uid', Uuid::fromString($userId));
        }

        if (null !== $followingOf) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Follow f WHERE f.followed = p.user AND f.follower = :follower)')
                ->setParameter('follower', Uuid::fromString($followingOf));
        }

        if (null !== $q && '' !== $q) {
            $qb->andWhere('(LOWER(p.title) LIKE :q OR LOWER(p.description) LIKE :q OR LOWER(u.name) LIKE :q OR LOWER(u.username) LIKE :q)')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        if ('popular' === $order) {
            $qb->addSelect('(SELECT COUNT(r.user) FROM App\Entity\Reaction r WHERE r.photo = p) AS HIDDEN likes')
                ->orderBy('likes', 'DESC')
                ->addOrderBy('p.createdAt', 'DESC');
        } else {
            $qb->orderBy('p.createdAt', 'DESC');
        }

        return $qb->setMaxResults($limit)->setFirstResult($offset)->getQuery()->getResult();
    }

    /** Fotografie di un profilo: pubbliche, oppure tutte per il proprietario. */
    public function forProfile(string $userId, bool $publicOnly, int $limit = 48): array
    {
        $qb = $this->createQueryBuilder('p')->addSelect('u')->join('p.user', 'u')
            ->andWhere('u.id = :uid')->setParameter('uid', Uuid::fromString($userId))
            ->orderBy('p.createdAt', 'DESC')->setMaxResults($limit);

        if ($publicOnly) {
            $qb->andWhere('p.visibility = :vis')->andWhere('p.hidden = false')->setParameter('vis', 'PUBLIC');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Tutte le foto non nascoste di un autore, comprese quelle private: serve
     * al selettore con cui si partecipa a una sfida.
     *
     * @return list<Photo>
     */
    public function own(User $user, int $limit = 200): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.user = :user')->setParameter('user', $user)
            ->andWhere('p.hidden = false')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /** @return list<Photo> */
    public function byIds(array $ids, int $limit = 48): array
    {
        if (!$ids) {
            return [];
        }

        return $this->baseQuery()
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (string $id): Uuid => Uuid::fromString($id), $ids))
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Percorsi di categoria di una foto: "landscape" o "landscape.sky".
     *
     * @return list<string>
     */
    public function categoriesOf(Photo $photo): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT genre, section FROM "PhotoCategory" WHERE "photoId" = :id ORDER BY position ASC',
            ['id' => $photo->getId()->toRfc4122()],
        );

        return array_map(static function (array $row): string {
            $section = (string) ($row['section'] ?? '');

            return '' === $section ? (string) $row['genre'] : $row['genre'].'.'.$section;
        }, $rows);
    }

    /** Altre foto pubbliche dello stesso genere, esclusa quella indicata. */
    public function moreOfGenre(Photo $photo, int $limit = 6): array
    {
        $photos = $this->publicFeed(genre: $photo->getGenre(), limit: $limit + 1);

        return array_slice($this->withoutCurrent($photos, $photo), 0, $limit);
    }

    /** Altre foto pubbliche dello stesso autore, esclusa quella indicata. */
    public function moreOfAuthor(Photo $photo, int $limit = 6): array
    {
        $photos = $this->publicFeed(userId: $photo->getUser()->getId()->toRfc4122(), limit: $limit + 1);

        return array_slice($this->withoutCurrent($photos, $photo), 0, $limit);
    }

    /**
     * @param list<Photo> $photos
     *
     * @return list<Photo>
     */
    private function withoutCurrent(array $photos, Photo $current): array
    {
        return array_values(array_filter(
            $photos,
            static fn (Photo $p): bool => !$p->getId()->equals($current->getId()),
        ));
    }

    /**
     * Foto nuove che non hanno ancora ricevuto commenti: il feed "Accogli".
     *
     * @return list<Photo>
     */
    public function welcome(int $limit = 24): array
    {
        return $this->baseQuery()
            ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Comment c WHERE c.photo = p AND c.hidden = false)')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Foto attualmente in vetrina (Light/spotlight), dalla piu' recente.
     *
     * @return list<Photo>
     */
    public function spotlight(int $limit = 6): array
    {
        $now = new \DateTimeImmutable();

        return $this->baseQuery()
            ->andWhere('EXISTS (SELECT 1 FROM App\Entity\Spotlight s WHERE s.photo = p AND s.startsAt <= :now AND s.endsAt >= :now)')
            ->setParameter('now', $now)
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Foto pubbliche con coordinate, per la mappa; filtrabili per genere.
     *
     * @return list<Photo>
     */
    public function pins(?string $genre = null, int $limit = 1000): array
    {
        $qb = $this->baseQuery()
            ->andWhere('p.lat IS NOT NULL')
            ->andWhere('p.lng IS NOT NULL')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit);

        if (null !== $genre) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\PhotoCategory c WHERE c.photo = p AND c.genre = :genre)')
                ->setParameter('genre', $genre);
        }

        return $qb->getQuery()->getResult();
    }

    /** True quando la foto e' visibile a tutti (pubblica e non nascosta). */
    public function isPublic(Photo $photo): bool
    {
        return 'PUBLIC' === $photo->getVisibility()
            && !$photo->isHidden()
            && null === $photo->getUser()->getBlockedAt();
    }

    /**
     * Foto scelte per il portfolio pubblico di un autore, nell'ordine deciso
     * da lui. Rispecchia photosOf() di src/services/portfolio.ts.
     *
     * @return list<Photo>
     */
    public function portfolioPhotos(User $user): array
    {
        return $this->baseQuery()
            ->andWhere('p.user = :user')->setParameter('user', $user)
            ->andWhere('p.portfolioPos IS NOT NULL')
            ->orderBy('p.portfolioPos', 'ASC')
            ->getQuery()->getResult();
    }

    private function baseQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('p')->addSelect('u')->join('p.user', 'u')
            ->andWhere('p.visibility = :visibility')->setParameter('visibility', 'PUBLIC')
            ->andWhere('p.hidden = false')
            ->andWhere('u.blockedAt IS NULL');
    }
}
