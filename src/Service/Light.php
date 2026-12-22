<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ExtraPost;
use App\Entity\LightEntry;
use App\Entity\Photo;
use App\Entity\Spotlight;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * "Luce": l'attenzione data diventa attenzione ricevuta. Ogni premio conta una
 * volta sola (con tetti giornalieri), i giri completi diventano post extra e la
 * serie giornaliera ha un bonus settimanale. E' il porting di
 * src/services/light.ts.
 */
final class Light
{
    /** Quantita' di luce e tetto giornaliero per ciascun motivo. */
    public const RULES = [
        'like' => [1, 20],
        'remark' => [1, 20],
        'comment' => [5, 10],
        'welcome' => [8, 10],
        'post' => [10, 1],
        'missions' => [15, 1],
    ];

    /** Ogni 50 punti di luce diventano un post extra, valido 30 giorni. */
    public const EXTRA_COST = 50;
    public const EXTRA_DAYS = 30;
    public const STREAK_BONUS = 25;
    public const WELCOME_HOURS = 72;

    /** Like premiati tra le stesse due persone nell'arco di 7 giorni. */
    private const RING_LIMIT = 8;

    /** Una missione al giorno per ciascun gruppo (dare, parlare, produrre). */
    private const MISSIONS = [
        'give' => ['react' => 5, 'new_people' => 3],
        'talk' => ['comment' => 2, 'welcome' => 1, 'reply' => 1],
        'make' => ['post' => 1, 'follow' => 1],
    ];

    /** Commenti generici ("che bella!") che non meritano luce. */
    private const GENERIC = '/^(bell[aoie]|bellissim[aoie]|wow+|top|super|nice|great|cool|love( it)?|amazing|stark|toll|sch[öo]n|geil|klasse|mega|wunderschön|stupend[ao]|fantastic[ao]?|complimenti|bravo|brava|grazie|thanks|danke|merci|gracias|bedankt|mooi|prachtig|magnifique|genial|preciosa?|foto|photo|bild|shot|pic|scatto|picture|(?:[\s!.,❤🔥👍😍✨]|\uFE0F)+)*$/iu';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Tracker $tracker,
        private readonly Notifier $notifier,
    ) {
    }

    /** Data come "2026-12-22". */
    public static function ymd(?\DateTimeImmutable $d = null): string
    {
        return ($d ?? new \DateTimeImmutable())->format('Y-m-d');
    }

    /** Un commento vale luce solo se e' una frase vera, non "bella foto!". */
    public function isQuality(string $body): bool
    {
        $text = trim($body);
        $words = array_values(array_filter(preg_split('/\s+/u', $text) ?: [], static fn (string $w): bool => '' !== $w));

        return mb_strlen($text) >= 20
            && \count($words) >= 4
            && 1 !== preg_match(self::GENERIC, $text)
            && \count(array_unique(array_map('mb_strtolower', $words))) >= 3;
    }

    /** Primo commento di un altro su una foto delle ultime 72 ore. */
    public function isWelcome(Photo $photo, string $commenterId): bool
    {
        if ($photo->getUser()->getId()->toRfc4122() === $commenterId
            || $photo->getCreatedAt() < new \DateTimeImmutable(sprintf('-%d hours', self::WELCOME_HOURS))) {
            return false;
        }

        $others = (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')->from(\App\Entity\Comment::class, 'c')
            ->andWhere('c.photo = :photo')->andWhere('c.user <> :author')
            ->setParameter('photo', $photo)->setParameter('author', $photo->getUser())
            ->getQuery()->getSingleScalarResult();
        $taken = (int) $this->em->createQueryBuilder()
            ->select('COUNT(l.id)')->from(LightEntry::class, 'l')
            ->andWhere('l.reason = :reason')->andWhere('l.ref = :ref')
            ->setParameter('reason', 'welcome')->setParameter('ref', $photo->getId()->toRfc4122())
            ->getQuery()->getSingleScalarResult();

        return 0 === $others && 0 === $taken;
    }

    /** Registra l'attivita' di oggi e aggiorna la serie (blocco settimanale per Prime). */
    public function touch(User $user): void
    {
        $today = self::ymd();
        if ($user->getLastActiveDay() === $today) {
            return;
        }
        $streak = $user->getStreak();
        $freeze = $user->getStreakFreezeWeek();
        if ($user->getLastActiveDay() === self::ymd(new \DateTimeImmutable('-1 day'))) {
            ++$streak;
        } elseif ($user->getLastActiveDay() === self::ymd(new \DateTimeImmutable('-2 days'))
            && 'PRO' === $user->getPlan() && $user->getStreakFreezeWeek() !== $this->isoWeek()) {
            $freeze = $this->isoWeek();
            ++$streak;
            $this->tracker->track('streak_saved', $user, ['streak' => $streak]);
        } else {
            $streak = 1;
        }

        $bonus = 0 === $streak % 7;
        $user->setStreak($streak)
            ->setStreakFreezeWeek($freeze)
            ->setLastActiveDay($today)
            ->setStreakBest(max($user->getStreakBest(), $streak));
        $this->em->flush();

        if ($bonus) {
            $this->addLight($user, self::STREAK_BONUS);
            $this->em->persist((new LightEntry())
                ->setUser($user)
                ->setAmount(self::STREAK_BONUS)
                ->setReason('streak')
                ->setRef(sprintf('streak-%d-%s', $streak, $today))
                ->setDay($today));
            $this->em->flush();
            $this->tracker->track('streak_milestone', $user, ['streak' => $streak]);
            $this->convert($user);
        }
    }

    /** Trasforma i giri completi di luce in post extra; restituisce quanti. */
    public function convert(User $user): int
    {
        $light = $this->lightOf($user);
        $n = intdiv($light, self::EXTRA_COST);
        if ($n < 1) {
            return 0;
        }
        $cost = $n * self::EXTRA_COST;
        $expiresAt = new \DateTimeImmutable(sprintf('+%d days', self::EXTRA_DAYS));

        $affected = $this->em->createQuery(
            'UPDATE App\Entity\User u SET u.light = u.light - :cost WHERE u.id = :id AND u.light >= :cost'
        )->setParameter('cost', $cost)->setParameter('id', $user->getId())->execute();
        if (!$affected) {
            return 0;
        }
        for ($i = 0; $i < $n; ++$i) {
            $this->em->persist((new ExtraPost())->setUser($user)->setExpiresAt($expiresAt));
        }
        $this->em->persist((new LightEntry())
            ->setUser($user)
            ->setAmount(-$cost)
            ->setReason('extra_post')
            ->setRef(Uuid::v7()->toRfc4122())
            ->setDay(self::ymd()));
        $this->em->flush();

        $this->tracker->track('extra_post_granted', $user, ['n' => $n]);
        $this->notifier->notify($user, 'extra_post', null, null, (string) $n);

        return $n;
    }

    /**
     * Post extra non ancora usati e ancora validi, dal piu' vicino alla scadenza.
     * Gli scaduti vengono rimossi per sempre.
     *
     * @return list<ExtraPost>
     */
    public function extras(User $user): array
    {
        $this->em->createQuery('DELETE FROM App\Entity\ExtraPost e WHERE e.user = :user AND e.usedAt IS NULL AND e.expiresAt <= :now')
            ->setParameter('user', $user)->setParameter('now', new \DateTimeImmutable())->execute();

        /** @var list<ExtraPost> $list */
        $list = $this->em->getRepository(ExtraPost::class)
            ->findBy(['user' => $user, 'usedAt' => null], ['expiresAt' => 'ASC']);

        return $list;
    }

    /** Consuma il post extra che scade prima; false quando non ce ne sono. */
    public function useExtra(User $user, Photo $photo): bool
    {
        $first = $this->extras($user)[0] ?? null;
        if (null === $first) {
            return false;
        }
        $affected = $this->em->createQuery(
            'UPDATE App\Entity\ExtraPost e SET e.usedAt = :now, e.photoId = :photo WHERE e.id = :id AND e.usedAt IS NULL'
        )->setParameter('now', new \DateTimeImmutable())
            ->setParameter('photo', $photo->getId())
            ->setParameter('id', $first->getId())
            ->execute();

        return $affected > 0;
    }

    /** Serie da mostrare: si azzera se ieri non c'e' stata attivita'. */
    public function currentStreak(User $user): int
    {
        if (null === $user->getLastActiveDay()) {
            return 0;
        }
        $start = new \DateTimeImmutable('today');
        $last = new \DateTimeImmutable($user->getLastActiveDay().'T00:00:00');
        $days = (int) round(($start->getTimestamp() - $last->getTimestamp()) / 86400);

        return $days <= 1 || (2 === $days && 'PRO' === $user->getPlan() && $user->getStreakFreezeWeek() !== $this->isoWeek())
            ? $user->getStreak()
            : 0;
    }

    /** Assegna la luce per un'azione; 0 quando non spetta. */
    public function earn(User $user, string $reason, string $ref, ?string $otherId = null): int
    {
        if (!isset(self::RULES[$reason])) {
            return 0;
        }
        [$amount, $cap] = self::RULES[$reason];
        $uid = $user->getId()->toRfc4122();
        if ($otherId === $uid) {
            return 0;
        }
        if ($this->countEntries($user, reasons: [$reason], ref: $ref) > 0) {
            return 0;
        }

        $blocked = $this->countEntries($user, reasons: [$reason], day: self::ymd()) >= $cap
            || ('like' === $reason && null !== $otherId
                && $this->countRingLikes($user, $otherId) >= self::RING_LIMIT);

        if (!$blocked) {
            try {
                $entry = (new LightEntry())
                    ->setUser($user)->setAmount($amount)->setReason($reason)
                    ->setRef($ref)->setDay(self::ymd());
                if (null !== $otherId) {
                    $entry->setOtherUserId(Uuid::fromString($otherId));
                }
                $this->em->persist($entry);
                $this->em->flush();
                $this->addLight($user, $amount);
            } catch (\Throwable) {
                return 0;
            }
        }

        $this->touch($user);
        if ($blocked) {
            return 0;
        }
        $this->convert($user);

        return $amount + ('missions' === $reason ? 0 : $this->checkMissions($user));
    }

    /**
     * Le tre missioni di oggi, scelte in modo stabile per utente e giorno.
     *
     * @return list<array{key: string, target: int, progress: int, done: bool}>
     */
    public function missions(User $user): array
    {
        $day = self::ymd();
        $out = [];
        foreach (self::MISSIONS as $group => $options) {
            $keys = array_keys($options);
            $key = $keys[crc32($user->getId()->toRfc4122().$day.$group) % \count($keys)];
            $target = $options[$key];
            $progress = min($target, $this->progress($user, $key));
            $out[] = ['key' => $key, 'target' => $target, 'progress' => $progress, 'done' => $progress >= $target];
        }

        return $out;
    }

    /** Premia una sola volta quando tutte le missioni di oggi sono complete. */
    public function checkMissions(User $user): int
    {
        foreach ($this->missions($user) as $mission) {
            if (!$mission['done']) {
                return 0;
            }
        }
        $gained = $this->earn($user, 'missions', self::ymd());
        if ($gained > 0) {
            $this->tracker->track('missions_completed', $user);
        }

        return $gained;
    }

    /**
     * Assegna un premio dopo un'azione e restituisce il nuovo stato.
     *
     * @return array{gained: int, balance: int, streak: int}
     */
    public function reward(User $user, string $reason, string $ref, ?string $otherId = null): array
    {
        $gained = $this->earn($user, $reason, $ref, $otherId);

        return ['gained' => $gained, 'balance' => $this->lightOf($user), 'streak' => $this->currentStreak($user)];
    }

    /** True quando al Prime spetta ancora la vetrina gratuita di questo mese. */
    public function proSpotlightAvailable(User $user): bool
    {
        return 'PRO' === $user->getPlan()
            && 0 === $this->countEntries($user, reasons: ['pro_spotlight'], ref: substr(self::ymd(), 0, 7));
    }

    /** Vetrina attiva dell'utente, oppure null. */
    public function activeSpotlightOf(User $user): ?Spotlight
    {
        return $this->em->getRepository(Spotlight::class)->createQueryBuilder('s')
            ->andWhere('s.user = :user')->andWhere('s.endsAt > :now')
            ->setParameter('user', $user)->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /** Mette una foto in vetrina; restituisce la chiave dell'errore, o null. */
    public function spotlight(User $user, Photo $photo): ?string
    {
        $free = $this->proSpotlightAvailable($user);
        $error = !$photo->getUser()->getId()->equals($user->getId())
            ? 'vote.error.not_yours'
            : ('PUBLIC' !== $photo->getVisibility() || $photo->isHidden() || null !== $photo->getSeries()
                ? 'light.error.not_public'
                : (null !== $this->activeSpotlightOf($user)
                    ? 'light.error.active'
                    : (!$free
                        ? ('PRO' === $user->getPlan() ? 'light.error.month_used' : 'light.error.pro_only')
                        : null)));
        if (null !== $error) {
            return $error;
        }

        $spotlight = (new Spotlight())
            ->setPhoto($photo)->setUser($user)
            ->setEndsAt(new \DateTimeImmutable('+1 day'));
        $this->em->persist($spotlight);
        $this->em->persist((new LightEntry())
            ->setUser($user)->setAmount(0)->setReason('pro_spotlight')
            ->setRef(substr(self::ymd(), 0, 7))->setDay(self::ymd()));
        $this->em->flush();
        $this->tracker->track('spotlight', $user, ['free' => $free, 'spotlight' => $spotlight->getId()->toRfc4122()]);

        return null;
    }

    /**
     * Id delle foto in vetrina, dalla piu' recente.
     *
     * @return list<string>
     */
    public function activeSpotlights(int $limit = 2): array
    {
        /** @var list<Spotlight> $list */
        $list = $this->em->getRepository(Spotlight::class)->createQueryBuilder('s')
            ->join('s.photo', 'p')
            ->andWhere('s.endsAt > :now')
            ->andWhere('p.visibility = :vis')->andWhere('p.hidden = false')
            ->setParameter('now', new \DateTimeImmutable())->setParameter('vis', 'PUBLIC')
            ->orderBy('s.startsAt', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();

        return array_map(static fn (Spotlight $s): string => $s->getPhoto()->getId()->toRfc4122(), $list);
    }

    /**
     * Coda "Accogli": foto recenti senza commenti di altri, i nuovi in cima.
     *
     * @return list<string>
     */
    public function welcomeQueue(User $me, int $limit = 24): array
    {
        /** @var list<Photo> $rows */
        $rows = $this->em->getRepository(Photo::class)->createQueryBuilder('p')
            ->addSelect('u')->join('p.user', 'u')
            ->andWhere('p.visibility = :vis')->andWhere('p.hidden = false')
            ->andWhere('p.series IS NULL')->andWhere('p.user <> :me')
            ->andWhere('p.createdAt >= :since')
            ->setParameter('vis', 'PUBLIC')->setParameter('me', $me)
            ->setParameter('since', new \DateTimeImmutable(sprintf('-%d hours', self::WELCOME_HOURS)))
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()->getResult();

        $comments = $this->commentAuthors(array_map(static fn (Photo $p): string => $p->getId()->toRfc4122(), $rows));

        $rows = array_values(array_filter($rows, static function (Photo $p) use ($comments): bool {
            $author = $p->getUser()->getId()->toRfc4122();
            foreach ($comments[$p->getId()->toRfc4122()] ?? [] as $uid) {
                if ($uid !== $author) {
                    return false;
                }
            }

            return true;
        }));
        usort($rows, static fn (Photo $a, Photo $b): int => $b->getUser()->getCreatedAt() <=> $a->getUser()->getCreatedAt()
            ?: $b->getCreatedAt() <=> $a->getCreatedAt());

        return array_map(
            static fn (Photo $p): string => $p->getId()->toRfc4122(),
            \array_slice($rows, 0, $limit),
        );
    }

    /**
     * Storico della luce dell'utente, dal piu' recente.
     *
     * @return list<LightEntry>
     */
    public function history(User $user, int $limit = 30): array
    {
        /** @var list<LightEntry> $list */
        $list = $this->em->getRepository(LightEntry::class)
            ->findBy(['user' => $user], ['createdAt' => 'DESC'], $limit);

        return $list;
    }

    /** Saldo luce aggiornato letto dal database. */
    private function lightOf(User $user): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('u.light')->from(User::class, 'u')
            ->andWhere('u.id = :id')->setParameter('id', $user->getId())
            ->getQuery()->getSingleScalarResult();
    }

    /** Incremento atomico della luce dell'utente. */
    private function addLight(User $user, int $amount): void
    {
        $this->em->createQuery('UPDATE App\Entity\User u SET u.light = u.light + :amount WHERE u.id = :id')
            ->setParameter('amount', $amount)->setParameter('id', $user->getId())->execute();
    }

    /**
     * @param list<string>|null $reasons
     */
    private function countEntries(User $user, ?array $reasons = null, ?string $day = null, ?string $ref = null): int
    {
        $qb = $this->em->createQueryBuilder()->select('COUNT(l.id)')->from(LightEntry::class, 'l')
            ->andWhere('l.user = :user')->setParameter('user', $user);
        if (null !== $reasons) {
            $qb->andWhere('l.reason IN (:reasons)')->setParameter('reasons', $reasons);
        }
        if (null !== $day) {
            $qb->andWhere('l.day = :day')->setParameter('day', $day);
        }
        if (null !== $ref) {
            $qb->andWhere('l.ref = :ref')->setParameter('ref', $ref);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** Like premiati dallo stesso utente verso lo stesso autore negli ultimi 7 giorni. */
    private function countRingLikes(User $user, string $otherId): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(l.id)')->from(LightEntry::class, 'l')
            ->andWhere('l.user = :user')->andWhere('l.reason = :reason')
            ->andWhere('l.otherUserId = :other')->andWhere('l.createdAt >= :since')
            ->setParameter('user', $user)->setParameter('reason', 'like')
            ->setParameter('other', Uuid::fromString($otherId))
            ->setParameter('since', new \DateTimeImmutable('-7 days'))
            ->getQuery()->getSingleScalarResult();
    }

    /** Avanzamento di oggi per una chiave di missione. */
    private function progress(User $user, string $key): int
    {
        $since = new \DateTimeImmutable('today');
        switch ($key) {
            case 'react':
                return (int) $this->em->createQueryBuilder()
                    ->select('COUNT(r.user)')->from(\App\Entity\Reaction::class, 'r')
                    ->join('r.photo', 'p')
                    ->andWhere('r.user = :user')->andWhere('r.createdAt >= :since')->andWhere('p.user <> :user')
                    ->setParameter('user', $user)->setParameter('since', $since)
                    ->getQuery()->getSingleScalarResult();
            case 'new_people':
                return (int) $this->em->createQueryBuilder()
                    ->select('COUNT(r.user)')->from(\App\Entity\Reaction::class, 'r')
                    ->join('r.photo', 'p')->join('p.user', 'pu')
                    ->andWhere('r.user = :user')->andWhere('r.createdAt >= :since')->andWhere('p.user <> :user')
                    ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Follow f WHERE f.followed = pu AND f.follower = :user)')
                    ->setParameter('user', $user)->setParameter('since', $since)
                    ->getQuery()->getSingleScalarResult();
            case 'comment':
                return $this->countEntries($user, ['remark', 'comment', 'welcome'], self::ymd());
            case 'welcome':
                return $this->countEntries($user, ['welcome'], self::ymd());
            case 'reply':
                return (int) $this->em->createQueryBuilder()
                    ->select('COUNT(c.id)')->from(\App\Entity\Comment::class, 'c')
                    ->andWhere('c.user = :user')->andWhere('c.createdAt >= :since')->andWhere('c.parent IS NOT NULL')
                    ->setParameter('user', $user)->setParameter('since', $since)
                    ->getQuery()->getSingleScalarResult();
            case 'post':
                return (int) $this->em->createQueryBuilder()
                    ->select('COUNT(p.id)')->from(Photo::class, 'p')
                    ->andWhere('p.user = :user')->andWhere('p.createdAt >= :since')
                    ->andWhere('p.series IS NULL')->andWhere('p.visibility = :vis')
                    ->setParameter('user', $user)->setParameter('since', $since)->setParameter('vis', 'PUBLIC')
                    ->getQuery()->getSingleScalarResult();
            case 'follow':
                return (int) $this->em->createQueryBuilder()
                    ->select('COUNT(f.follower)')->from(\App\Entity\Follow::class, 'f')
                    ->andWhere('f.follower = :user')->andWhere('f.createdAt >= :since')
                    ->setParameter('user', $user)->setParameter('since', $since)
                    ->getQuery()->getSingleScalarResult();
            default:
                return 0;
        }
    }

    /**
     * Autori dei commenti per foto.
     *
     * @param list<string> $photoIds
     *
     * @return array<string, list<string>>
     */
    private function commentAuthors(array $photoIds): array
    {
        if (!$photoIds) {
            return [];
        }
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT c."photoId" AS p, c."userId" AS u FROM "Comment" c WHERE c."photoId" IN (:ids)',
            ['ids' => $photoIds],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::STRING],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row['p']][] = $row['u'];
        }

        return $out;
    }

    /** Settimana ISO come "2026-W45". */
    private function isoWeek(): string
    {
        return (new \DateTimeImmutable())->format('o-\WW');
    }
}
