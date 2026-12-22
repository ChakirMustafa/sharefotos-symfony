<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Abbonamenti a pagamento: periodi di fatturazione, scadenza del preavviso di
 * disdetta ed effetti di disdetta, ripensamento e passaggio a Prime. Rispecchia
 * src/services/billing.ts (senza Stripe: il progetto usa la modalita' demo).
 */
final class Billing
{
    /** Una disdetta deve arrivare con almeno tanti giorni di preavviso. */
    public const NOTICE_DAYS = 15;

    /** Il preavviso si conta nei giorni di calendario di questo fuso. */
    public const TZ = 'Europe/Berlin';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Periodo di fatturazione di un utente, con "month" come predefinito. */
    public function intervalOf(User $u): string
    {
        $interval = $u->getProInterval();

        return \is_string($interval) && \in_array($interval, AppExtension::INTERVALS, true) ? $interval : 'month';
    }

    /** Lo stesso giorno dopo un periodo; il 31 diventa l'ultimo di un mese corto. */
    public function addInterval(\DateTimeImmutable $d, string $interval): \DateTimeImmutable
    {
        $d = $d->setTimezone(new \DateTimeZone('UTC'));
        $day = (int) $d->format('j');
        $first = $d->setDate((int) $d->format('Y'), (int) $d->format('n'), 1);
        $next = $first->modify(sprintf('+%d months', AppExtension::MONTHS[$interval] ?? 1));
        $last = (int) $next->format('t');
        $next = $next->setDate((int) $next->format('Y'), (int) $next->format('n'), min($day, $last));

        return $next->setTime((int) $d->format('G'), (int) $d->format('i'), (int) $d->format('s'));
    }

    /**
     * Primo istante "troppo tardi": un periodo che finisce il 1 dicembre si
     * puo' disdire fino alla fine del 15 novembre.
     */
    public function deadline(\DateTimeImmutable $end): \DateTimeImmutable
    {
        $w = $this->wall($end);

        return $this->midnight($w['y'], $w['m'], $w['d'] - self::NOTICE_DAYS);
    }

    /**
     * Stato dell'abbonamento: periodo corrente, scadenza in caso di disdetta
     * e momento ultimo per disdire.
     *
     * @return array{interval: string, renewsAt: \DateTimeImmutable, endsAt: ?\DateTimeImmutable, deadline: \DateTimeImmutable, ifCancelled: \DateTimeImmutable}|null
     */
    public function state(User $u, ?\DateTimeImmutable $now = null): ?array
    {
        $now ??= new \DateTimeImmutable();
        $renews = $u->getProRenewsAt();
        if (!$this->isPaid($u) || null === $renews) {
            return null;
        }
        $interval = $this->intervalOf($u);
        $renewsAt = $this->renewal($renews, $interval, $now);
        $ifCancelled = $this->effectiveEnd($renewsAt, $interval, $now);

        return [
            'interval' => $interval,
            'renewsAt' => $renewsAt,
            'endsAt' => $u->getProEndsAt(),
            'deadline' => $this->deadline($ifCancelled),
            'ifCancelled' => $ifCancelled,
        ];
    }

    /** Un piano a pagamento senza Stripe (demo) procede periodo dopo periodo. */
    public function startDemo(User $u, string $plan, string $interval, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();
        $u->setPlan($plan)
            ->setProInterval($interval)
            ->setProRenewsAt($this->addInterval($now, $interval))
            ->setProEndsAt(null)
            ->setProCanceledAt(null);
        $this->em->flush();
    }

    /** Chiude Prime quando la disdetta e' scaduta e tiene aggiornata la data del periodo. */
    public function settle(User $u, ?\DateTimeImmutable $now = null): User
    {
        $now ??= new \DateTimeImmutable();
        if (!$this->isPaid($u)) {
            return $u;
        }
        $endsAt = $u->getProEndsAt();
        if (null !== $endsAt && $endsAt <= $now) {
            $u->setPlan('FREE')->setProEndsAt(null)->setProRenewsAt(null)->setProCanceledAt(null)->setStripeSubscriptionId(null);
            $this->em->flush();

            return $u;
        }
        $renews = $u->getProRenewsAt();
        if (null !== $renews && $renews <= $now) {
            $u->setProRenewsAt($this->renewal($renews, $this->intervalOf($u), $now));
            $this->em->flush();
        }

        return $u;
    }

    /** Data in cui la disdetta inviata ora ha effetto; null quando non serve. */
    public function cancel(User $u, ?\DateTimeImmutable $now = null): ?\DateTimeImmutable
    {
        $now ??= new \DateTimeImmutable();
        $s = $this->state($u, $now);
        if (null === $s || null !== $u->getProEndsAt()) {
            return null;
        }
        $u->setProEndsAt($s['ifCancelled'])->setProCanceledAt($now);
        $this->em->flush();

        return $s['ifCancelled'];
    }

    /** Cambiare idea e' possibile finche' Prime non e' terminato. */
    public function resume(User $u): void
    {
        if (!$this->isPaid($u) || null === $u->getProEndsAt()) {
            return;
        }
        $u->setProEndsAt(null)->setProCanceledAt(null);
        $this->em->flush();
    }

    /** Da Plus a Prime ha effetto subito, il periodo resta lo stesso. */
    public function upgrade(User $u): void
    {
        if ('PLUS' !== $u->getPlan()) {
            return;
        }
        $u->setPlan('PRO')->setProEndsAt(null)->setProCanceledAt(null);
        $this->em->flush();
    }

    public function isPaid(User $u): bool
    {
        return \in_array($u->getPlan(), ['PLUS', 'PRO'], true);
    }

    /** Il periodo che l'abbonamento ha raggiunto fino a ora. */
    private function renewal(\DateTimeImmutable $start, string $interval, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $end = $start;
        while ($end <= $now) {
            $end = $this->addInterval($end, $interval);
        }

        return $end;
    }

    /** Quando ha effetto una disdetta inviata ora: questo periodo, o quello dopo. */
    private function effectiveEnd(\DateTimeImmutable $renewsAt, string $interval, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $end = $this->renewal($renewsAt, $interval, $now);
        while ($now > $this->deadline($end)) {
            $end = $this->addInterval($end, $interval);
        }

        return $end;
    }

    /**
     * Componenti orarie del fuso aziendale di un istante: y, m, d e il
     * timestamp che si otterrebbe leggendo quelle componenti come UTC.
     *
     * @return array{y: int, m: int, d: int, utc: int}
     */
    private function wall(\DateTimeImmutable $d): array
    {
        $local = $d->setTimezone(new \DateTimeZone(self::TZ));
        $y = (int) $local->format('Y');
        $m = (int) $local->format('n');
        $day = (int) $local->format('j');

        return [
            'y' => $y,
            'm' => $m,
            'd' => $day,
            'utc' => gmmktime((int) $local->format('G'), (int) $local->format('i'), 0, $m, $day, $y),
        ];
    }

    /** L'istante UTC della mezzanotte del fuso aziendale in una data civile. */
    private function midnight(int $y, int $m, int $d): \DateTimeImmutable
    {
        $guess = (int) gmmktime(0, 0, 0, $m, $d, $y);
        $wall = $this->wall((new \DateTimeImmutable('@'.$guess))->setTimezone(new \DateTimeZone('UTC')));

        return (new \DateTimeImmutable('@'.($guess - ($wall['utc'] - $guess))))->setTimezone(new \DateTimeZone('UTC'));
    }
}
