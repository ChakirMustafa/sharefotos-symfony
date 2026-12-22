<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\FriendRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Amicizie fra utenti: stato della relazione mostrato sul profilo e azioni
 * sulle richieste (inviare, accettare, rifiutare, annullare, rimuovere).
 * E' il porting di src/services/friends.ts.
 */
final class Relationship
{
    /** Una richiesta rifiutata puo' essere ripetuta dopo una settimana. */
    private const RESEND_AFTER = 7 * 86400;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Cosa vede il visitatore sul profilo di un altro: none, sent, received,
     * friends o declined (con l'id della richiesta in corso, se esiste).
     *
     * @return array{status: string, id: ?string}
     */
    public function between(?User $viewer, User $other): array
    {
        if (null === $viewer || $viewer->getId()->equals($other->getId())) {
            return ['status' => 'none', 'id' => null];
        }

        /** @var list<FriendRequest> $rows */
        $rows = $this->em->createQuery(
            'SELECT r FROM App\Entity\FriendRequest r'
            .' WHERE (r.from = :a AND r.to = :b) OR (r.from = :b AND r.to = :a)'
        )->setParameter('a', $viewer)->setParameter('b', $other)->getResult();

        foreach ($rows as $row) {
            if ('ACCEPTED' === $row->getStatus()) {
                return ['status' => 'friends', 'id' => $row->getId()->toRfc4122()];
            }
        }
        foreach ($rows as $row) {
            if ($row->getFrom()->getId()->equals($other->getId()) && 'PENDING' === $row->getStatus()) {
                return ['status' => 'received', 'id' => $row->getId()->toRfc4122()];
            }
        }
        foreach ($rows as $row) {
            if (!$row->getFrom()->getId()->equals($viewer->getId())) {
                continue;
            }
            if ('PENDING' === $row->getStatus()) {
                return ['status' => 'sent', 'id' => $row->getId()->toRfc4122()];
            }
            if ('DECLINED' === $row->getStatus()) {
                $at = $row->getRespondedAt()?->getTimestamp() ?? 0;
                if (time() - $at < self::RESEND_AFTER) {
                    return ['status' => 'declined', 'id' => $row->getId()->toRfc4122()];
                }
            }
        }

        return ['status' => 'none', 'id' => null];
    }

    /** Invia una richiesta; se l'altro ha gia' chiesto, diventa subito amicizia. */
    public function send(User $from, User $to): ?string
    {
        if ($from->getId()->equals($to->getId()) || null !== $to->getBlockedAt()) {
            return 'friends.error.invalid';
        }
        $rel = $this->between($from, $to);
        if ('received' === $rel['status']) {
            return $this->respond($from, (string) $rel['id'], true);
        }
        if ('none' !== $rel['status']) {
            return 'friends.error.exists';
        }

        $this->em->persist((new FriendRequest())->setFrom($from)->setTo($to));
        $this->em->flush();

        return null;
    }

    /** Solo il destinatario risponde a una richiesta in sospeso. */
    public function respond(User $me, string $id, bool $accept): ?string
    {
        $request = $this->find($id);
        if (null === $request || !$request->getTo()->getId()->equals($me->getId()) || 'PENDING' !== $request->getStatus()) {
            return 'friends.error.invalid';
        }

        $request->setStatus($accept ? 'ACCEPTED' : 'DECLINED')->setRespondedAt(new \DateTimeImmutable());
        if ($accept) {
            // Una richiesta incrociata nella direzione opposta non serve piu'
            $this->em->createQuery(
                'DELETE App\Entity\FriendRequest r WHERE r.from = :me AND r.to = :other AND r.status = :pending'
            )->setParameter('me', $me)->setParameter('other', $request->getFrom())->setParameter('pending', 'PENDING')
                ->execute();
        }
        $this->em->flush();

        return null;
    }

    public function cancel(User $me, string $id): void
    {
        $this->em->createQuery('DELETE App\Entity\FriendRequest r WHERE r.id = :id AND r.from = :me AND r.status = :pending')
            ->setParameter('id', $id)->setParameter('me', $me)->setParameter('pending', 'PENDING')
            ->execute();
    }

    public function unfriend(User $me, User $other): void
    {
        $this->em->createQuery(
            'DELETE App\Entity\FriendRequest r WHERE r.status = :accepted'
            .' AND ((r.from = :me AND r.to = :other) OR (r.from = :other AND r.to = :me))'
        )->setParameter('accepted', 'ACCEPTED')->setParameter('me', $me)->setParameter('other', $other)
            ->execute();
    }

    /** Numero di amicizie accettate di un utente. */
    public function count(User $user): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(r.id) FROM App\Entity\FriendRequest r WHERE r.status = :accepted AND (r.from = :me OR r.to = :me)'
        )->setParameter('accepted', 'ACCEPTED')->setParameter('me', $user)->getSingleScalarResult();
    }

    /**
     * Amicizie accettate, con l'utente dall'altra parte della relazione.
     *
     * @return list<array{request: FriendRequest, user: User}>
     */
    public function friends(User $me): array
    {
        $rows = $this->em->createQuery(
            'SELECT r, f, t FROM App\Entity\FriendRequest r JOIN r.from f JOIN r.to t'
            .' WHERE r.status = :accepted AND (r.from = :me OR r.to = :me) ORDER BY r.respondedAt DESC'
        )->setParameter('accepted', 'ACCEPTED')->setParameter('me', $me)->getResult();

        $friends = [];
        foreach ($rows as $row) {
            $other = $row->getFrom()->getId()->equals($me->getId()) ? $row->getTo() : $row->getFrom();
            if (null === $other->getBlockedAt()) {
                $friends[] = ['request' => $row, 'user' => $other];
            }
        }

        return $friends;
    }

    /**
     * Richieste ricevute o inviate, con entrambe le parti caricate.
     *
     * @return list<FriendRequest>
     */
    public function requests(User $me, bool $incoming): array
    {
        return $this->em->createQuery(
            'SELECT r, f, t FROM App\Entity\FriendRequest r JOIN r.from f JOIN r.to t'
            .' WHERE '.($incoming ? 'r.to' : 'r.from').' = :me ORDER BY r.createdAt DESC'
        )->setParameter('me', $me)->getResult();
    }

    private function find(string $id): ?FriendRequest
    {
        try {
            return $this->em->find(FriendRequest::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
