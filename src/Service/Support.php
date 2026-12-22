<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SupportMessage;
use App\Entity\SupportTicket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Richieste di assistenza: apertura di un ticket, conversazione con la persona
 * che lo ha aperto e gestione dello stato. E' il porting di
 * src/services/support.ts del progetto Node, senza notifiche, e-mail e
 * tracciamento eventi, che avranno i loro servizi dedicati.
 */
final class Support
{
    /** Argomenti tra cui si puo' scegliere aprendo una richiesta. */
    public const CATEGORIES = ['account', 'login', 'billing', 'upload', 'bug', 'content', 'privacy', 'feature', 'other'];

    public const STATUSES = ['OPEN', 'WAITING', 'CLOSED'];

    public const PRIORITIES = ['LOW', 'NORMAL', 'HIGH', 'URGENT'];

    /** Ordine di importanza delle priorita' nella coda del team. */
    private const RANK = ['URGENT' => 0, 'HIGH' => 1, 'NORMAL' => 2, 'LOW' => 3];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Attachments $attachments,
    ) {
    }

    /** Browser e sistema operativo leggibili, ricavati dallo user agent. */
    public function browserOf(string $ua): string
    {
        $browser = '';
        if (1 === preg_match('#Edg/(\d+)#', $ua, $m)) {
            $browser = 'Edge '.$m[1];
        } elseif (1 === preg_match('#Firefox/(\d+)#', $ua, $m)) {
            $browser = 'Firefox '.$m[1];
        } elseif (1 === preg_match('#Chrome/(\d+)#', $ua, $m)) {
            $browser = 'Chrome '.$m[1];
        } elseif (1 === preg_match('#Version/(\d+[.\d]*).*Safari#', $ua, $m)) {
            $browser = 'Safari '.$m[1];
        }

        $os = '';
        if (1 === preg_match('#iPhone|iPad#', $ua)) {
            $os = 'iOS';
        } elseif (1 === preg_match('#Android#', $ua)) {
            $os = 'Android';
        } elseif (1 === preg_match('#Mac OS X#', $ua)) {
            $os = 'macOS';
        } elseif (1 === preg_match('#Windows#', $ua)) {
            $os = 'Windows';
        } elseif (1 === preg_match('#Linux#', $ua)) {
            $os = 'Linux';
        }

        $parts = array_filter([$browser, $os]);

        return [] !== $parts ? implode(' · ', $parts) : mb_substr($ua, 0, 60);
    }

    /**
     * Apre una nuova richiesta con il suo primo messaggio.
     *
     * @param array<string, mixed> $context
     */
    public function open(
        ?User $user,
        string $name,
        string $email,
        string $category,
        string $subject,
        string $body,
        ?UploadedFile $file,
        string $locale,
        array $context,
    ): SupportTicket {
        $attachment = $this->attachments->store($file);
        // I membri paganti e i problemi di pagamento passano avanti
        $priority = (null !== $user && \in_array($user->getPlan(), ['PLUS', 'PRO'], true)) || 'billing' === $category ? 'HIGH' : 'NORMAL';

        $ticket = (new SupportTicket())
            ->setNumber($this->nextNumber())
            ->setToken($this->token())
            ->setUser($user)
            ->setName($user?->getName() ?? $name)
            ->setEmail($user?->getEmail() ?? $email)
            ->setCategory($category)
            ->setSubject($subject)
            ->setPriority($priority)
            ->setLocale($locale)
            ->setContext($context + ['plan' => $user?->getPlan() ?? 'GUEST']);

        $message = (new SupportMessage())
            ->setTicket($ticket)
            ->setAuthor($user)
            ->setBody($body)
            ->setAttachment($attachment);

        $this->em->persist($ticket);
        $this->em->persist($message);
        $this->em->flush();

        return $ticket;
    }

    /** Messaggio della persona che ha aperto la richiesta: la riporta in cima. */
    public function answer(SupportTicket $ticket, ?User $user, string $body, ?UploadedFile $file): void
    {
        $message = (new SupportMessage())
            ->setTicket($ticket)
            ->setAuthor($user)
            ->setBody($body)
            ->setAttachment($this->attachments->store($file));

        $ticket->setStatus('OPEN')
            ->setClosedAt(null)
            ->setLastUserAt(new \DateTimeImmutable())
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->em->persist($message);
        $this->em->flush();
    }

    /** Cambia lo stato della richiesta, registrando l'eventuale chiusura. */
    public function setStatus(SupportTicket $ticket, string $status): void
    {
        $ticket->setStatus($status)
            ->setClosedAt('CLOSED' === $status ? new \DateTimeImmutable() : null)
            ->setUpdatedAt(new \DateTimeImmutable());
        $this->em->flush();
    }

    /**
     * Risposta o nota del team: la nota interna resta solo tra i colleghi e non
     * tocca la richiesta; la risposta pubblica la porta in attesa dell'utente e,
     * se non assegnata, la affida a chi risponde. E' il porting di staffPost().
     */
    public function teamReply(SupportTicket $ticket, User $admin, string $body, ?UploadedFile $file, bool $internal): void
    {
        $message = (new SupportMessage())
            ->setTicket($ticket)
            ->setAuthor($admin)
            ->setStaff(true)
            ->setInternal($internal)
            ->setBody($body)
            ->setAttachment($this->attachments->store($file));

        $this->em->persist($message);

        // Una nota interna resta al team: la richiesta non cambia stato
        if (!$internal) {
            $ticket->setStatus('WAITING')
                ->setClosedAt(null)
                ->setUpdatedAt(new \DateTimeImmutable());
            if (null === $ticket->getAssignee()) {
                $ticket->setAssignee($admin);
            }
        }

        $this->em->flush();
    }

    /**
     * Messaggi di una richiesta, dal piu' vecchio; le note interne restano al
     * team e si includono solo quando serve.
     *
     * @return list<SupportMessage>
     */
    public function messages(SupportTicket $ticket, bool $includeInternal = false): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('m', 'a')
            ->from(SupportMessage::class, 'm')
            ->leftJoin('m.author', 'a')
            ->andWhere('m.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('m.createdAt', 'ASC');

        if (!$includeInternal) {
            $qb->andWhere('m.internal = false');
        }

        return $qb->getQuery()->getResult();
    }

    /** Richieste aperte da un utente: il contatore mostrato nella pagina help. */
    public function openCount(?User $user): int
    {
        if (null === $user) {
            return 0;
        }

        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(SupportTicket::class, 't')
            ->andWhere('t.user = :user')
            ->andWhere('t.status <> :closed')
            ->setParameter('user', $user)
            ->setParameter('closed', 'CLOSED')
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Ordina una lista di richieste: prima le piu' urgenti, poi quelle in
     * attesa da piu' tempo.
     *
     * @template T of SupportTicket
     *
     * @param list<T> $list
     *
     * @return list<T>
     */
    public static function sortByPriority(array $list): array
    {
        usort($list, static fn (SupportTicket $a, SupportTicket $b): int => (self::RANK[$a->getPriority()] ?? 9) <=> (self::RANK[$b->getPriority()] ?? 9)
            ?: $a->getLastUserAt() <=> $b->getLastUserAt());

        return $list;
    }

    /** Il prossimo numero progressivo del ticket. */
    private function nextNumber(): int
    {
        $max = $this->em->createQueryBuilder()
            ->select('MAX(t.number)')
            ->from(SupportTicket::class, 't')
            ->getQuery()->getSingleScalarResult();

        return (int) $max + 1;
    }

    /** Segreto opaco con cui un ospite rientra nella propria richiesta. */
    private function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }
}
