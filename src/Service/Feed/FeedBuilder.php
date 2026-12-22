<?php

declare(strict_types=1);

namespace App\Service\Feed;

use App\Entity\Photo;
use App\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Arricchisce una lista di foto con i dati aggregati del feed (reazioni,
 * commenti, salvataggi, autori seguiti). Corrisponde a reactionSummaries() +
 * feed() di src/services/photos.ts.
 */
final class FeedBuilder
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<Photo> $photos
     *
     * @return list<FeedItem>
     */
    public function build(array $photos, ?User $viewer): array
    {
        if (!$photos) {
            return [];
        }

        $ids = array_map(static fn (Photo $p): string => $p->getId()->toRfc4122(), $photos);
        [$totals, $tops] = $this->reactions($ids);
        $mine = $this->ownReactions($ids, $viewer);
        $comments = $this->counts('Comment', $ids, ['hidden = false']);
        $openCritiques = $this->counts('CritiqueRequest', $ids, ["status = 'OPEN'"]);
        $saved = $this->savedIds($ids, $viewer);
        $following = $this->followingIds($viewer);

        $items = [];
        foreach ($photos as $photo) {
            $id = $photo->getId()->toRfc4122();
            $items[] = new FeedItem(
                photo: $photo,
                likes: $totals[$id] ?? 0,
                top: $tops[$id] ?? [],
                mine: $mine[$id] ?? null,
                comments: $comments[$id] ?? 0,
                saved: isset($saved[$id]),
                following: isset($following[$photo->getUser()->getId()->toRfc4122()]),
                critiqueOpen: ($openCritiques[$id] ?? 0) > 0,
            );
        }

        return $items;
    }

    /**
     * @param list<string> $ids
     *
     * @return array{0: array<string, int>, 1: array<string, list<string>>}
     */
    private function reactions(array $ids): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT "photoId", kind, COUNT(*) AS n FROM "Reaction" WHERE "photoId" IN (:ids) GROUP BY "photoId", kind ORDER BY n DESC',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        $totals = [];
        $tops = [];
        foreach ($rows as $row) {
            $pid = $row['photoId'];
            $totals[$pid] = ($totals[$pid] ?? 0) + (int) $row['n'];
            if (\count($tops[$pid] ?? []) < 3) {
                $tops[$pid][] = $row['kind'];
            }
        }

        return [$totals, $tops];
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function ownReactions(array $ids, ?User $viewer): array
    {
        if (null === $viewer) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT "photoId", kind FROM "Reaction" WHERE "userId" = :user AND "photoId" IN (:ids)',
            ['user' => $viewer->getId()->toRfc4122(), 'ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        $mine = [];
        foreach ($rows as $row) {
            $mine[$row['photoId']] = $row['kind'];
        }

        return $mine;
    }

    /**
     * @param list<string>  $ids
     * @param list<string>  $conditions
     *
     * @return array<string, int>
     */
    private function counts(string $table, array $ids, array $conditions): array
    {
        $where = implode(' AND ', array_merge(['"photoId" IN (:ids)'], $conditions));
        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT "photoId", COUNT(*) AS n FROM "%s" WHERE %s GROUP BY "photoId"', $table, $where),
            ['ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['photoId']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, true>
     */
    private function savedIds(array $ids, ?User $viewer): array
    {
        if (null === $viewer) {
            return [];
        }

        $rows = $this->connection->fetchFirstColumn(
            'SELECT "photoId" FROM "SavedPhoto" WHERE "userId" = :user AND "photoId" IN (:ids)',
            ['user' => $viewer->getId()->toRfc4122(), 'ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        return array_fill_keys($rows, true);
    }

    /** @return array<string, true> id degli utenti seguiti dal visitatore */
    private function followingIds(?User $viewer): array
    {
        if (null === $viewer) {
            return [];
        }

        $rows = $this->connection->fetchFirstColumn(
            'SELECT "followedId" FROM "Follow" WHERE "followerId" = :user',
            ['user' => $viewer->getId()->toRfc4122()],
        );

        return array_fill_keys($rows, true);
    }
}
