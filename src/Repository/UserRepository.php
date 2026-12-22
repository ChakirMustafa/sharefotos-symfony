<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Interrogazioni sugli utenti: ricerca per nome/username e classifica degli
 * autori piu' prolifici mostrata in home.
 *
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** @return list<User> */
    public function search(string $q, int $limit = 8): array
    {
        $term = '%'.mb_strtolower(trim($q)).'%';
        if ('%%' === $term) {
            return [];
        }

        return $this->createQueryBuilder('u')
            ->andWhere('u.blockedAt IS NULL')
            ->andWhere('(LOWER(u.name) LIKE :q OR LOWER(u.username) LIKE :q)')
            ->setParameter('q', $term)
            ->orderBy('u.karma', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /** @return list<User> */
    public function findByUsername(string $username): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.username) = :username')
            ->setParameter('username', mb_strtolower($username))
            ->setMaxResults(1)
            ->getQuery()->getResult();
    }

    /**
     * Contatori sociali di un autore: seguaci e autori seguiti.
     *
     * @return array{followers: int, following: int}
     */
    public function followCounts(User $user): array
    {
        $id = $user->getId()->toRfc4122();
        $connection = $this->getEntityManager()->getConnection();

        return [
            'followers' => (int) $connection->fetchOne('SELECT COUNT(*) FROM "Follow" WHERE "followedId" = :id', ['id' => $id]),
            'following' => (int) $connection->fetchOne('SELECT COUNT(*) FROM "Follow" WHERE "followerId" = :id', ['id' => $id]),
        ];
    }

    /** True quando `$me` segue `$other`. */
    public function isFollowing(User $me, User $other): bool
    {
        return (bool) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM "Follow" WHERE "followerId" = :me AND "followedId" = :other',
            ['me' => $me->getId()->toRfc4122(), 'other' => $other->getId()->toRfc4122()],
        );
    }

    /**
     * Autori attivi suggeriti al visitatore: escluso l'utente corrente e gli
     * autori che segue gia', ordinati per karma.
     *
     * @return list<User>
     */
    public function suggestions(int $limit = 5, ?User $exclude = null): array
    {
        $qb = $this->createQueryBuilder('u')
            ->andWhere('u.blockedAt IS NULL')
            ->orderBy('u.karma', 'DESC')
            ->addOrderBy('u.createdAt', 'ASC')
            ->setMaxResults($limit);

        if (null !== $exclude) {
            $qb->andWhere('u.id <> :me')->setParameter('me', $exclude->getId());
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Autori con piu' fotografie pubbliche.
     *
     * @return list<array{user: User, n: int}>
     */
    public function topAuthors(int $limit = 6): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT p."userId" AS id, COUNT(*) AS n FROM "Photo" p JOIN "User" u ON u.id = p."userId"'
            .' WHERE p.visibility = \'PUBLIC\' AND p.hidden = false AND u."blockedAt" IS NULL'
            .' GROUP BY p."userId" ORDER BY n DESC LIMIT '.$limit,
        );

        if (!$rows) {
            return [];
        }

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['id']] = (int) $row['n'];
        }

        $users = $this->findBy(['id' => array_map(static fn (string $id): Uuid => Uuid::fromString($id), array_keys($counts))]);

        $authors = [];
        foreach ($users as $user) {
            $authors[] = ['user' => $user, 'n' => $counts[$user->getId()->toRfc4122()] ?? 0];
        }
        usort($authors, static fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        return $authors;
    }

    /**
     * Nomi utente dei portfolio pubblici: attivi e con un piano che li
     * comprende. Serve alla mappa del sito.
     *
     * @return list<string>
     */
    public function portfolioUsernames(): array
    {
        $rows = $this->createQueryBuilder('u')
            ->select('u.username')
            ->andWhere('u.portfolioOn = true')
            ->andWhere('u.blockedAt IS NULL')
            ->andWhere('u.plan IN (:plans)')
            ->setParameter('plans', ['PLUS', 'PRO'])
            ->getQuery()->getScalarResult();

        return array_map(static fn (array $row): string => (string) $row['username'], $rows);
    }
}
