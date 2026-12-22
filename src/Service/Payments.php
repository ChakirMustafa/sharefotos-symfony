<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Event;
use App\Entity\Payment;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Pagamenti e abbonamenti, visti dall'area admin: panoramica dei ricavi,
 * elenco abbonati con filtri, fatture con esportazione CSV e scheda cliente.
 * Rispecchia src/services/payments.ts del progetto Node.
 */
final class Payments
{
    /** Filtri dell'elenco abbonati. */
    public const SUB_FILTERS = ['all', 'plus', 'prime', 'ending', 'failed', 'demo', 'former'];

    /** Filtri dell'elenco fatture. */
    public const INVOICE_FILTERS = ['all', 'paid', 'failed', 'refunded'];

    /** Righe per pagina negli elenchi. */
    public const PER_PAGE = 30;

    /** Giorni di lookback per i pagamenti falliti mostrati come avviso. */
    private const FAILED_DAYS = 60;

    /** Cambi di piano mostrati nella cronologia di un cliente. */
    public const HISTORY = ['checkout_started', 'upgrade_plus', 'upgrade_pro', 'pro_cancelled', 'pro_resumed', 'pro_ended'];

    /** Mese di calendario valido, es. "2026-11". */
    public const MONTH = '/^\d{4}-(0[1-9]|1[0-2])$/';

    /** Fuso aziendale usato per raggruppare ricavi e fatture per mese. */
    private const TZ = 'Europe/Berlin';

    /** Piani a pagamento. */
    private const PAID = ['PLUS', 'PRO'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Billing $billing,
    ) {
    }

    /** Valore mensile di un abbonamento ai prezzi di oggi (0 per i piani gratuiti). */
    public function mrrOf(User $u): float
    {
        if (!\in_array($u->getPlan(), self::PAID, true)) {
            return 0.0;
        }
        $interval = $this->billing->intervalOf($u);
        $price = AppExtension::PRICES[$u->getPlan()][$interval] ?? 0.0;

        return $price / (AppExtension::MONTHS[$interval] ?? 1);
    }

    /** Collegamento al cruscotto Stripe (modalita' demo: sempre ambiente di test). */
    public function stripeLink(string $kind, string $id): string
    {
        return sprintf('https://dashboard.stripe.com/test/%s/%s', $kind, $id);
    }

    /**
     * Panoramica: MRR, ricavi, abbonamenti attivi, gruppi per piano/periodo e
     * ricavi degli ultimi 12 mesi.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $month = new \DateTimeImmutable('-30 days');
        $connection = $this->em->getConnection();

        /** @var list<User> $subs utenti con un piano a pagamento */
        $subs = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')
            ->andWhere('u.plan IN (:paid)')->setParameter('paid', self::PAID)
            ->getQuery()->getResult();

        $users = (int) $this->em->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u')
            ->getQuery()->getSingleScalarResult();

        $recent = $connection->fetchAllAssociative(
            'SELECT amount, refunded, tax FROM "Payment" WHERE status = :paid AND "createdAt" >= :month',
            ['paid' => 'paid', 'month' => $month->format('Y-m-d H:i:s')],
        );
        $all = $connection->fetchAssociative(
            'SELECT COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(refunded), 0) AS refunded, COUNT(*) AS n FROM "Payment" WHERE status = :paid',
            ['paid' => 'paid'],
        );
        $failed = $connection->fetchAllAssociative(
            'SELECT amount FROM "Payment" WHERE status = :failed AND "createdAt" >= :month',
            ['failed' => 'failed', 'month' => $month->format('Y-m-d H:i:s')],
        );

        $starts = $this->countEvents('checkout_started', $month);
        /** @var list<Event> $news */
        $news = $this->em->createQueryBuilder()->select('e')->from(Event::class, 'e')
            ->andWhere('e.name IN (:names)')->setParameter('names', ['upgrade_plus', 'upgrade_pro'])
            ->andWhere('e.createdAt >= :month')->setParameter('month', $month)
            ->getQuery()->getResult();
        $cancels = $this->countEvents('pro_cancelled', $month);
        $ended = $this->countEvents('pro_ended', $month);
        $ending = (int) $this->em->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u')
            ->andWhere('u.plan IN (:paid)')->andWhere('u.proEndsAt IS NOT NULL')->setParameter('paid', self::PAID)
            ->getQuery()->getSingleScalarResult();

        $real = array_values(array_filter($subs, static fn (User $u): bool => null !== $u->getStripeSubscriptionId()));
        $mrr = 0.0;
        foreach ($real as $u) {
            $mrr += $this->mrrOf($u);
        }

        // Piano e periodo di fatturazione affiancati, con il valore di ciascun gruppo
        $groups = [];
        foreach ($subs as $u) {
            $plan = $u->getPlan();
            $interval = $this->billing->intervalOf($u);
            $key = $plan.'.'.$interval;
            $groups[$key] ??= ['plan' => $plan, 'interval' => $interval, 'subs' => 0, 'demo' => 0, 'mrr' => 0.0];
            if (null !== $u->getStripeSubscriptionId()) {
                ++$groups[$key]['subs'];
                $groups[$key]['mrr'] += $this->mrrOf($u);
            } else {
                ++$groups[$key]['demo'];
            }
        }
        $groups = array_values($groups);
        usort($groups, static fn (array $a, array $b): int => ($b['mrr'] <=> $a['mrr']) ?: (($b['subs'] + $b['demo']) <=> ($a['subs'] + $a['demo'])));

        // Passare da Plus a Prime non e' un nuovo iscritto
        $newsCount = 0;
        foreach ($news as $e) {
            $props = $e->getProps() ?? [];
            if ('PLUS' !== ($props['from'] ?? null)) {
                ++$newsCount;
            }
        }

        $revenue30 = 0;
        $tax30 = 0;
        $refunds30 = 0;
        foreach ($recent as $row) {
            $revenue30 += (int) $row['amount'] - (int) $row['refunded'];
            $tax30 += (int) $row['tax'];
            $refunds30 += (int) $row['refunded'];
        }

        $failedAmount = 0;
        foreach ($failed as $row) {
            $failedAmount += (int) $row['amount'];
        }

        $plus = 0;
        $prime = 0;
        foreach ($subs as $u) {
            if ('PLUS' === $u->getPlan()) {
                ++$plus;
            } elseif ('PRO' === $u->getPlan()) {
                ++$prime;
            }
        }

        $total = \count($subs);

        return [
            'mrr' => $mrr,
            'paying' => \count($real),
            'arpu' => \count($real) ? $mrr / \count($real) : 0.0,
            'plus' => $plus,
            'prime' => $prime,
            'demo' => $total - \count($real),
            'users' => $users,
            'revenue30' => $revenue30,
            'tax30' => $tax30,
            'refunds30' => $refunds30,
            'revenueAll' => (int) $all['amount'] - (int) $all['refunded'],
            'payments' => (int) $all['n'],
            'failed30' => \count($failed),
            'failedAmount' => $failedAmount,
            'starts' => $starts,
            'news' => $newsCount,
            'cancels' => $cancels,
            'ended' => $ended,
            'ending' => $ending,
            'churn' => $total + $ended ? $ended / ($total + $ended) : 0.0,
            'groups' => $groups,
            'monthly' => $this->monthly(),
        ];
    }

    /**
     * Ricavi per mese di calendario (fuso aziendale) negli ultimi 12 mesi,
     * mesi vuoti inclusi.
     *
     * @return list<array{month: \DateTimeImmutable, cents: int, n: int}>
     */
    private function monthly(): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT to_char(date_trunc(\'month\', "createdAt" AT TIME ZONE \'UTC\' AT TIME ZONE \'Europe/Berlin\'), \'YYYY-MM\') AS m,'
            .' SUM(amount - refunded) AS cents, COUNT(*) AS n'
            .' FROM "Payment" WHERE status = :paid AND "createdAt" >= now() - interval \'12 months\' GROUP BY 1',
            ['paid' => 'paid'],
        );
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[(string) $row['m']] = ['cents' => (int) $row['cents'], 'n' => (int) $row['n']];
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $start = $now->setDate((int) $now->format('Y'), (int) $now->format('n'), 1)->modify('-11 months');
        $out = [];
        for ($i = 0; $i < 12; ++$i) {
            $d = $start->modify('+'.$i.' months');
            $m = $d->format('Y-m');
            $out[] = ['month' => $d, 'cents' => $byMonth[$m]['cents'] ?? 0, 'n' => $byMonth[$m]['n'] ?? 0];
        }

        return $out;
    }

    /**
     * Elenco abbonati filtrato e paginato, con conteggi per filtro, totale
     * pagato e stato dei pagamenti falliti.
     *
     * @return array{total: int, pages: int, counts: array<string, int>, rows: list<array{user: User, paid: int, failing: bool, interval: string, mrr: float}>}
     */
    public function subscribers(string $filter, string $q, int $page): array
    {
        $page = max(1, $page);
        $pageQb = $this->userFilterQb($filter);
        $this->applyUserSearch($pageQb, $q);

        $total = (int) (clone $pageQb)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        /** @var list<User> $users */
        $users = $pageQb
            ->orderBy('u.proRenewsAt', 'ASC')
            ->addOrderBy('u.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE)
            ->getQuery()->getResult();

        $counts = [];
        foreach (self::SUB_FILTERS as $f) {
            $counts[$f] = $this->countUsers($f);
        }

        $ids = array_map(static fn (User $u): string => $u->getId()->toRfc4122(), $users);
        $totals = $this->paidTotals($ids);
        $failing = $this->failingIds($ids);

        $rows = [];
        foreach ($users as $u) {
            $id = $u->getId()->toRfc4122();
            $rows[] = [
                'user' => $u,
                'paid' => $totals[$id] ?? 0,
                'failing' => isset($failing[$id]),
                'interval' => $this->billing->intervalOf($u),
                'mrr' => $this->mrrOf($u),
            ];
        }

        return [
            'total' => $total,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'counts' => $counts,
            'rows' => $rows,
        ];
    }

    /**
     * Fatture filtrate e paginate con conteggi per filtro e totali (lordo, IVA,
     * netto, rimborsi, incassato).
     *
     * @return array{total: int, pages: int, counts: array<string, int>, rows: list<Payment>, sums: array{gross: int, tax: int, net: int, refunded: int, collected: int}}
     */
    public function invoices(string $filter, string $q, string $month, int $page): array
    {
        $page = max(1, $page);

        $qb = $this->invoiceBase($q, $month);
        $this->applyInvoiceStatus($qb, $filter);
        $total = (int) (clone $qb)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();

        /** @var list<Payment> $rows */
        $rows = $qb
            ->orderBy('p.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE)
            ->getQuery()->getResult();

        $counts = [];
        foreach (self::INVOICE_FILTERS as $f) {
            $cq = $this->invoiceBase($q, $month);
            $this->applyInvoiceStatus($cq, $f);
            $counts[$f] = (int) $cq->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
        }

        $sumQb = $this->invoiceBase($q, $month);
        $this->applyInvoiceStatus($sumQb, $filter);
        $sumQb->andWhere('p.status = :paid')->setParameter('paid', 'paid');
        $sum = $sumQb
            ->select('COALESCE(SUM(p.amount), 0) AS amount, COALESCE(SUM(p.tax), 0) AS tax, COALESCE(SUM(p.refunded), 0) AS refunded')
            ->getQuery()->getSingleResult();

        $gross = (int) $sum['amount'];
        $tax = (int) $sum['tax'];
        $refunded = (int) $sum['refunded'];

        return [
            'total' => $total,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'counts' => $counts,
            'rows' => $rows,
            'sums' => ['gross' => $gross, 'tax' => $tax, 'net' => $gross - $tax, 'refunded' => $refunded, 'collected' => $gross - $refunded],
        ];
    }

    /**
     * Mesi con almeno una fattura, dal piu' recente, per il filtro di periodo.
     *
     * @return list<string>
     */
    public function invoiceMonths(): array
    {
        return $this->em->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT to_char("createdAt" AT TIME ZONE \'UTC\' AT TIME ZONE \'Europe/Berlin\', \'YYYY-MM\') AS m FROM "Payment" ORDER BY m DESC',
        );
    }

    /**
     * CSV punto e virgola con virgola decimale: si apre direttamente in Excel e
     * Numbers con le impostazioni europee.
     */
    public function invoicesCsv(string $filter, string $q, string $month): string
    {
        $qb = $this->invoiceBase($q, $month);
        $this->applyInvoiceStatus($qb, $filter);
        /** @var list<Payment> $rows */
        $rows = $qb->orderBy('p.createdAt', 'ASC')->getQuery()->getResult();

        $eur = static fn (int $cents): string => str_replace('.', ',', number_format($cents / 100, 2, '.', ''));
        $cell = static fn (mixed $v): string => '"'.str_replace('"', '""', \is_string($v) ? $v : (string) ($v ?? '')).'"';
        $day = static fn (\DateTimeInterface $d): string => $d->setTimezone(new \DateTimeZone(self::TZ))->format('Y-m-d');
        $head = ['date', 'invoice', 'stripe_invoice', 'status', 'customer', 'email', 'stripe_customer', 'plan', 'interval', 'currency', 'gross', 'vat', 'net', 'refunded'];

        $lines = [];
        foreach ($rows as $p) {
            $user = $p->getUser();
            $plan = $p->getPlan();
            $cells = [
                $day($p->getCreatedAt()),
                $p->getNumber(),
                $p->getStripeInvoiceId(),
                $p->getStatus(),
                $user?->getName(),
                $user?->getEmail(),
                $p->getStripeCustomerId(),
                null !== $plan ? AppExtension::PLANS[AppExtension::planOf($plan)] : '',
                $p->getInterval(),
                strtoupper($p->getCurrency()),
                $eur($p->getAmount()),
                $eur($p->getTax()),
                $eur($p->getAmount() - $p->getTax()),
                $eur($p->getRefunded()),
            ];
            $lines[] = implode(';', array_map($cell, $cells));
        }

        return "\u{FEFF}".implode("\r\n", array_merge([implode(';', $head)], $lines))."\r\n";
    }

    /**
     * Scheda cliente: anagrafica, pagamenti, cronologia dei cambi di piano e
     * totale pagato. Null quando l'id non e' un uuid valido o il cliente non esiste.
     *
     * @return array<string, mixed>|null
     */
    public function customer(string $userId): ?array
    {
        try {
            $id = Uuid::fromString($userId);
        } catch (\InvalidArgumentException) {
            return null;
        }
        $user = $this->em->find(User::class, $id);
        if (!$user instanceof User) {
            return null;
        }

        /** @var list<Payment> $payments */
        $payments = $this->em->createQueryBuilder()->select('p')->from(Payment::class, 'p')
            ->andWhere('p.user = :user')->setParameter('user', $user)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()->getResult();

        /** @var list<Event> $history */
        $history = $this->em->createQueryBuilder()->select('e')->from(Event::class, 'e')
            ->andWhere('e.user = :user')->setParameter('user', $user)
            ->andWhere('e.name IN (:names)')->setParameter('names', self::HISTORY)
            ->orderBy('e.createdAt', 'DESC')->setMaxResults(50)
            ->getQuery()->getResult();

        $paid = 0;
        foreach ($payments as $p) {
            if ('paid' === $p->getStatus()) {
                $paid += $p->getAmount() - $p->getRefunded();
            }
        }

        return [
            'user' => $user,
            'payments' => $payments,
            'history' => $history,
            'paid' => $paid,
            'interval' => $this->billing->intervalOf($user),
            'mrr' => $this->mrrOf($user),
            'stripe' => [
                'customer' => null !== $user->getStripeCustomerId() ? $this->stripeLink('customers', $user->getStripeCustomerId()) : null,
                'subscription' => null !== $user->getStripeSubscriptionId() ? $this->stripeLink('subscriptions', $user->getStripeSubscriptionId()) : null,
            ],
        ];
    }

    /** Condizione DQL di un filtro dell'elenco abbonati. */
    private function userFilterQb(string $filter): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u');

        switch ($filter) {
            case 'plus':
                $qb->andWhere('u.plan = :plus')->setParameter('plus', 'PLUS');
                break;
            case 'prime':
                $qb->andWhere('u.plan = :prime')->setParameter('prime', 'PRO');
                break;
            case 'ending':
                $qb->andWhere('u.plan IN (:paid)')->andWhere('u.proEndsAt IS NOT NULL')->setParameter('paid', self::PAID);
                break;
            case 'failed':
                $qb->andWhere('EXISTS (SELECT 1 FROM '.Payment::class.' p WHERE p.user = u AND p.status = :failed AND p.createdAt >= :failedSince)')
                    ->setParameter('failed', 'failed')
                    ->setParameter('failedSince', $this->failedSince());
                break;
            case 'demo':
                $qb->andWhere('u.plan IN (:paid)')->andWhere('u.stripeSubscriptionId IS NULL')->setParameter('paid', self::PAID);
                break;
            case 'former':
                $qb->andWhere('u.plan = :free')
                    ->andWhere('(EXISTS (SELECT 1 FROM '.Payment::class.' p WHERE p.user = u) OR u.stripeCustomerId IS NOT NULL)')
                    ->setParameter('free', 'FREE');
                break;
            default: // all
                $qb->andWhere('u.plan IN (:paid)')->setParameter('paid', self::PAID);
        }

        return $qb;
    }

    /** Ricerca libera dell'elenco abbonati: nome, @utente, e-mail o cus_…. */
    private function applyUserSearch(QueryBuilder $qb, string $q): void
    {
        if ('' === $q) {
            return;
        }
        $qb->andWhere('(LOWER(u.name) LIKE :qterm OR LOWER(u.username) LIKE :quser OR LOWER(u.email) LIKE :qterm OR u.stripeCustomerId = :qexact)')
            ->setParameter('qterm', '%'.mb_strtolower($q).'%')
            ->setParameter('quser', '%'.mb_strtolower(preg_replace('/^@/', '', $q)).'%')
            ->setParameter('qexact', $q);
    }

    /** Numero di utenti che rientrano in un filtro (senza ricerca libera). */
    private function countUsers(string $filter): int
    {
        return (int) $this->userFilterQb($filter)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Totale pagato (lordo meno rimborsi) per ciascun utente indicato.
     *
     * @param list<string> $ids
     *
     * @return array<string, int>
     */
    private function paidTotals(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT "userId" AS id, SUM(amount - refunded) AS total FROM "Payment" WHERE "userId" IN (:ids) AND status = :paid GROUP BY "userId"',
            ['ids' => $ids, 'paid' => 'paid'],
            ['ids' => ArrayParameterType::STRING],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['id']] = (int) $row['total'];
        }

        return $out;
    }

    /**
     * Utenti, tra quelli indicati, con un pagamento fallito negli ultimi giorni.
     *
     * @param list<string> $ids
     *
     * @return array<string, int>
     */
    private function failingIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $rows = $this->em->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT "userId" FROM "Payment" WHERE "userId" IN (:ids) AND status = :failed AND "createdAt" >= :since',
            ['ids' => $ids, 'failed' => 'failed', 'since' => $this->failedSince()->format('Y-m-d H:i:s')],
            ['ids' => ArrayParameterType::STRING],
        );

        return array_flip($rows);
    }

    /** Base comune delle query sulle fatture: ricerca e periodo. */
    private function invoiceBase(string $q, string $month): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->select('p', 'u')->from(Payment::class, 'p')->leftJoin('p.user', 'u');
        $this->applyInvoiceSearch($qb, $q);
        $this->applyInvoiceMonth($qb, $month);

        return $qb;
    }

    /** Ricerca libera delle fatture: numero, id Stripe, cliente o utente. */
    private function applyInvoiceSearch(QueryBuilder $qb, string $q): void
    {
        if ('' === $q) {
            return;
        }
        $qb->andWhere(
            '(LOWER(p.number) LIKE :iterm OR p.stripeInvoiceId = :iexact OR p.stripeCustomerId = :iexact'
            .' OR LOWER(u.name) LIKE :iterm OR LOWER(u.email) LIKE :iterm OR LOWER(u.username) LIKE :iuser)',
        )
            ->setParameter('iterm', '%'.mb_strtolower($q).'%')
            ->setParameter('iexact', $q)
            ->setParameter('iuser', '%'.mb_strtolower(preg_replace('/^@/', '', $q)).'%');
    }

    /** Filtro di periodo: mese di calendario nel fuso aziendale, se valido. */
    private function applyInvoiceMonth(QueryBuilder $qb, string $month): void
    {
        if (1 !== preg_match(self::MONTH, $month)) {
            return;
        }
        [$y, $m] = array_map('intval', explode('-', $month));
        $tz = new \DateTimeZone(self::TZ);
        $utc = new \DateTimeZone('UTC');
        $start = (new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $y, $m), $tz))->setTimezone($utc);
        $end = (new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $y, $m), $tz))->modify('+1 month')->setTimezone($utc);
        $qb->andWhere('p.createdAt >= :start')->andWhere('p.createdAt < :end')
            ->setParameter('start', $start)->setParameter('end', $end);
    }

    /** Stato di una fattura in base al filtro scelto. */
    private function applyInvoiceStatus(QueryBuilder $qb, string $filter): void
    {
        switch ($filter) {
            case 'paid':
                $qb->andWhere('p.status = :stPaid')->andWhere('p.refunded = 0')->setParameter('stPaid', 'paid');
                break;
            case 'failed':
                $qb->andWhere('p.status = :stFailed')->setParameter('stFailed', 'failed');
                break;
            case 'refunded':
                $qb->andWhere('p.refunded > 0');
                break;
            default: // all
        }
    }

    /** Numero di eventi con un dato nome a partire da un istante. */
    private function countEvents(string $name, \DateTimeImmutable $since): int
    {
        return (int) $this->em->createQueryBuilder()->select('COUNT(e.id)')->from(Event::class, 'e')
            ->andWhere('e.name = :name')->setParameter('name', $name)
            ->andWhere('e.createdAt >= :since')->setParameter('since', $since)
            ->getQuery()->getSingleScalarResult();
    }

    /** Istante oltre il quale un pagamento fallito non e' piu' segnalato. */
    private function failedSince(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('-'.self::FAILED_DAYS.' days');
    }
}
