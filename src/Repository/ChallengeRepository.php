<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Challenge;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Sfide fotografiche settimanali: quella in corso, la prossima e l'archivio con
 * il numero di partecipanti. Rispecchia src/services/challenges.ts.
 *
 * @extends ServiceEntityRepository<Challenge>
 */
final class ChallengeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Challenge::class);
    }

    /** Sfida in corso: iniziata e non ancora conclusa. */
    public function active(): ?Challenge
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.startsAt <= :now')->andWhere('c.endsAt >= :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('c.startsAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /** Prossima sfida in programma. */
    public function next(): ?Challenge
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.startsAt > :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('c.startsAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function findBySlug(string $slug): ?Challenge
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Gli slug di tutte le sfide, dalla piu' recente.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c.slug')
            ->orderBy('c.startsAt', 'DESC')
            ->getQuery()->getScalarResult();

        return array_map(static fn (array $row): string => (string) $row['slug'], $rows);
    }

    /**
     * Archivio delle sfide con il numero di partecipanti (voci presentate).
     *
     * @return list<array{challenge: Challenge, n: int}>
     */
    public function allWithCounts(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT c.id, COUNT(e.id) AS n FROM "Challenge" c LEFT JOIN "ChallengeEntry" e ON e."challengeId" = c.id'
            .' GROUP BY c.id ORDER BY c."startsAt" DESC',
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['id']] = (int) $row['n'];
        }

        $challenges = $this->createQueryBuilder('c')->orderBy('c.startsAt', 'DESC')->getQuery()->getResult();

        return array_map(static fn (Challenge $c): array => [
            'challenge' => $c,
            'n' => $counts[$c->getId()->toRfc4122()] ?? 0,
        ], $challenges);
    }
}
