<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Analysis;
use App\Entity\Event;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Quote di utilizzo: analisi AI del mese e caricamenti della settimana (con i
 * post extra guadagnati). Rispecchia src/services/usage.ts.
 */
final class Usage
{
    /** Una settimana espressa in secondi. */
    private const WEEK = 7 * 86400;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Light $light,
    ) {
    }

    /**
     * Analisi AI usate nel mese corrente rispetto al limite del piano.
     *
     * @return array{used: int, limit: int, remaining: int}
     */
    public function thisMonth(User $user): array
    {
        $start = new \DateTimeImmutable('first day of this month 00:00:00');
        $used = (int) $this->em->createQueryBuilder()
            ->select('COUNT(a.id)')->from(Analysis::class, 'a')
            ->andWhere('a.user = :user')->andWhere('a.createdAt >= :since')
            ->setParameter('user', $user)->setParameter('since', $start)
            ->getQuery()->getSingleScalarResult();
        $limit = AppExtension::ANALYSES_LIMITS[AppExtension::planOf($user)];

        return ['used' => $used, 'limit' => $limit, 'remaining' => max(0, $limit - $used)];
    }

    /**
     * Caricamenti degli ultimi sette giorni piu' i post extra guadagnati; il
     * prossimo spazio libero si apre una settimana dopo il caricamento che
     * blocca. Eliminare una foto non restituisce lo spazio.
     *
     * @return array{used: int, limit: int, remaining: int, next: ?\DateTimeImmutable, extras: list<\App\Entity\ExtraPost>, useExtra: bool}
     */
    public function uploadsThisWeek(User $user, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $since = $now->modify(sprintf('-%d seconds', self::WEEK));
        $this->light->convert($user);

        /** @var list<Event> $events */
        $events = $this->em->createQueryBuilder()
            ->select('e')->from(Event::class, 'e')
            ->andWhere('e.user = :user')->andWhere('e.name = :name')->andWhere('e.createdAt >= :since')
            ->setParameter('user', $user)->setParameter('name', 'photo_upload')->setParameter('since', $since)
            ->orderBy('e.createdAt', 'ASC')
            ->getQuery()->getResult();

        $extras = $this->light->extras($user);
        // Il team non ha limite settimanale
        $limit = 'ADMIN' === $user->getRole()
            ? \PHP_INT_MAX
            : (int) (AppExtension::FEATURES[AppExtension::planOf($user)]['uploads_week'] ?? 0);

        // I post pubblicati con un post extra non consumano la quota settimanale
        $counted = array_values(array_filter(
            $events,
            static fn (Event $e): bool => true !== (($e->getProps() ?? [])['extra'] ?? false),
        ));
        $used = \count($counted);
        $weekly = max(0, $limit - $used);
        $next = $used >= $limit ? $counted[$used - $limit]->getCreatedAt()->modify(sprintf('+%d seconds', self::WEEK)) : null;

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $weekly + \count($extras),
            'next' => $next,
            'extras' => $extras,
            'useExtra' => 0 === $weekly,
        ];
    }
}
