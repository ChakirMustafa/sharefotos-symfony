<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Messaggi privati fra utenti. Si puo' scrivere ad amici, a chi si segue e a
 * chi ci segue (o a chi ricambia il follow). E' il porting di
 * src/services/messages.ts.
 */
final class Messages
{
    /** Messaggi caricati per volta scorrendo all'indietro nel tempo. */
    public const PAGE = 40;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly Tracker $tracker,
    ) {
    }

    /**
     * Rapporto fra due utenti dal punto di vista del primo: friends, mutual,
     * following, follower, oppure null quando non si possono scrivere.
     */
    public function relation(User $me, User $other): ?string
    {
        if ($me->getId()->equals($other->getId()) || null !== $other->getBlockedAt()) {
            return null;
        }

        $friends = (int) $this->em->createQuery(
            'SELECT COUNT(r.id) FROM App\Entity\FriendRequest r'
            .' WHERE r.status = :accepted'
            .' AND ((r.from = :me AND r.to = :other) OR (r.from = :other AND r.to = :me))'
        )->setParameter('accepted', 'ACCEPTED')->setParameter('me', $me)->setParameter('other', $other)
            ->getSingleScalarResult();
        if ($friends > 0) {
            return 'friends';
        }

        /** @var list<\App\Entity\Follow> $follows */
        $follows = $this->em->createQuery(
            'SELECT f FROM App\Entity\Follow f'
            .' WHERE (f.follower = :me AND f.followed = :other) OR (f.follower = :other AND f.followed = :me)'
        )->setParameter('me', $me)->setParameter('other', $other)->getResult();

        $iFollow = false;
        $theyFollow = false;
        foreach ($follows as $follow) {
            if ($follow->getFollower()->getId()->equals($me->getId())) {
                $iFollow = true;
            } else {
                $theyFollow = true;
            }
        }

        if ($iFollow && $theyFollow) {
            return 'mutual';
        }

        return $iFollow ? 'following' : ($theyFollow ? 'follower' : null);
    }

    /** Messaggi non letti ricevuti dall'utente. */
    public function unread(User $me): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(m.id) FROM App\Entity\Message m JOIN m.conversation c'
            .' WHERE (c.a = :me OR c.b = :me) AND m.sender <> :me AND m.readAt IS NULL AND m.deletedAt IS NULL'
        )->setParameter('me', $me)->getSingleScalarResult();
    }

    /**
     * Persone a cui si puo' scrivere: amici, chi si segue e chi ci segue,
     * ordinati per nome. `q` filtra per nome o username.
     *
     * @return list<User>
     */
    public function contacts(User $me, string $q = ''): array
    {
        $ids = $this->networkIds($me);
        if ([] === $ids) {
            return [];
        }

        $qb = $this->em->createQueryBuilder()
            ->select('u')->from(User::class, 'u')
            ->where('u.id IN (:ids)')
            ->andWhere('u.blockedAt IS NULL')
            ->orderBy('u.name', 'ASC')
            ->setMaxResults(20)
            ->setParameter('ids', array_map(static fn (string $id): Uuid => Uuid::fromString($id), $ids));

        if ('' !== $q) {
            $qb->andWhere('LOWER(u.name) LIKE :q OR LOWER(u.username) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Casella di posta: ultime conversazioni con l'ultimo messaggio e il numero
     * di messaggi non letti.
     *
     * @return list<array{other: User, last: Message, unread: int, at: \DateTimeImmutable}>
     */
    public function conversations(User $me): array
    {
        /** @var list<Conversation> $convs */
        $convs = $this->em->createQuery(
            'SELECT c, a, b FROM App\Entity\Conversation c JOIN c.a a JOIN c.b b'
            .' WHERE c.a = :me OR c.b = :me ORDER BY c.lastMessageAt DESC'
        )->setParameter('me', $me)->setMaxResults(50)->getResult();

        $rows = [];
        foreach ($convs as $conv) {
            $other = $conv->getA()->getId()->equals($me->getId()) ? $conv->getB() : $conv->getA();
            if (null !== $other->getBlockedAt()) {
                continue;
            }
            $last = $this->lastMessage($conv);
            if (null === $last) {
                continue;
            }
            $rows[] = [
                'other' => $other,
                'last' => $last,
                'unread' => $this->unreadIn($conv, $me),
                'at' => $conv->getLastMessageAt(),
            ];
        }

        return $rows;
    }

    /**
     * Una conversazione, dall'ultima pagina caricata all'indietro; aprirla segna
     * come letti i messaggi dell'altro.
     *
     * @return array{messages: list<Message>, more: bool}
     */
    public function thread(User $me, User $other, ?string $before = null): array
    {
        $conv = $this->conversationOf($me, $other);
        if (null === $conv) {
            return ['messages' => [], 'more' => false];
        }

        $dql = 'SELECT m FROM App\Entity\Message m WHERE m.conversation = :conv';
        $params = ['conv' => $conv];

        if (null !== $before && '' !== $before) {
            $cursor = $this->findInConversation($conv, $before);
            if (null !== $cursor) {
                $dql .= ' AND m.createdAt < :at';
                $params['at'] = $cursor->getCreatedAt();
            }
        }
        // Ordine decrescente per prendere la pagina piu' recente, poi risalita.
        $dql .= ' ORDER BY m.createdAt DESC';

        /** @var list<Message> $rows */
        $rows = $this->em->createQuery($dql)->setParameters($params)
            ->setMaxResults(self::PAGE + 1)->getResult();

        $more = \count($rows) > self::PAGE;
        $rows = \array_slice($rows, 0, self::PAGE);

        $this->markRead($conv, $other, $me);

        return ['messages' => array_reverse($rows), 'more' => $more];
    }

    /**
     * Invia un messaggio. In caso di rifiuto restituisce la chiave di
     * traduzione dell'errore, altrimenti il messaggio creato.
     */
    public function send(User $me, User $other, string $text): Message|string
    {
        $body = trim($text);
        if ('' === $body || mb_strlen($body) > 2000) {
            return 'messages.error.length';
        }
        if (null === $this->relation($me, $other)) {
            return 'messages.error.not_allowed';
        }

        $now = new \DateTimeImmutable();
        $conv = $this->conversationOf($me, $other);
        if (null === $conv) {
            [$a, $b] = $this->ordered($me, $other);
            $conv = (new Conversation())->setA($a)->setB($b);
            $this->em->persist($conv);
        }
        $conv->setLastMessageAt($now);

        $message = (new Message())->setConversation($conv)->setSender($me)->setBody($body);
        $this->em->persist($message);
        $this->em->flush();

        $this->notifier->notify($other, 'message', $me, null, $body);
        $this->tracker->track('message_sent', $me);

        return $message;
    }

    /**
     * Modifica o elimina un messaggio: solo il mittente, e un messaggio
     * eliminato resta come segnaposto. Ritorna il messaggio, la chiave di un
     * errore, oppure null quando non esiste o non e' tuo.
     */
    public function change(User $me, string $id, ?string $text): Message|string|null
    {
        $message = $this->findOwn($me, $id);
        if (null === $message) {
            return null;
        }

        $body = trim($text ?? '');
        if (null !== $text && ('' === $body || mb_strlen($body) > 2000)) {
            return 'messages.error.length';
        }

        if (null === $text) {
            $message->setBody('')->setDeletedAt(new \DateTimeImmutable());
            if (null === $message->getReadAt()) {
                $message->setReadAt(new \DateTimeImmutable());
            }
        } else {
            $message->setBody($body)->setEditedAt(new \DateTimeImmutable());
        }
        $this->em->flush();

        return $message;
    }

    /**
     * Forma pubblica di un messaggio per il client: il corpo di un messaggio
     * eliminato resta vuoto, le bandierine segnalano modifiche ed eliminazioni.
     *
     * @return array{id: string, body: string, at: string, edited: bool, deleted: bool}
     */
    public function view(Message $m): array
    {
        return [
            'id' => $m->getId()->toRfc4122(),
            'body' => null !== $m->getDeletedAt() ? '' : $m->getBody(),
            'at' => $m->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'edited' => null !== $m->getEditedAt(),
            'deleted' => null !== $m->getDeletedAt(),
        ];
    }

    /** La conversazione fra due utenti, se esiste gia'. */
    public function conversationOf(User $a, User $b): ?Conversation
    {
        [$x, $y] = $this->ordered($a, $b);

        return $this->em->getRepository(Conversation::class)->findOneBy(['a' => $x, 'b' => $y]);
    }

    /** Ordine stabile della coppia: id minore in `a`, maggiore in `b`. */
    private function ordered(User $a, User $b): array
    {
        return $a->getId()->toRfc4122() < $b->getId()->toRfc4122() ? [$a, $b] : [$b, $a];
    }

    /**
     * Altri utenti collegati all'utente: amici e follow in entrambe le
     * direzioni, come id in formato stringa.
     *
     * @return list<string>
     */
    private function networkIds(User $me): array
    {
        $id = $me->getId()->toRfc4122();
        $conn = $this->em->getConnection();

        $friendRows = $conn->fetchAllAssociative(
            'SELECT "fromId" AS a, "toId" AS b FROM "FriendRequest" WHERE status = :status AND ("fromId" = :id OR "toId" = :id)',
            ['status' => 'ACCEPTED', 'id' => $id],
        );
        $followRows = $conn->fetchAllAssociative(
            'SELECT "followerId" AS a, "followedId" AS b FROM "Follow" WHERE "followerId" = :id OR "followedId" = :id',
            ['id' => $id],
        );

        $ids = [];
        foreach ([...$friendRows, ...$followRows] as $row) {
            $other = $row['a'] === $id ? $row['b'] : $row['a'];
            if ($other !== $id) {
                $ids[$other] = true;
            }
        }

        return array_keys($ids);
    }

    private function lastMessage(Conversation $conv): ?Message
    {
        /** @var ?Message $message */
        $message = $this->em->createQuery(
            'SELECT m FROM App\Entity\Message m WHERE m.conversation = :conv ORDER BY m.createdAt DESC'
        )->setParameter('conv', $conv)->setMaxResults(1)->getOneOrNullResult();

        return $message;
    }

    private function unreadIn(Conversation $conv, User $me): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(m.id) FROM App\Entity\Message m'
            .' WHERE m.conversation = :conv AND m.sender <> :me AND m.readAt IS NULL'
        )->setParameter('conv', $conv)->setParameter('me', $me)->getSingleScalarResult();
    }

    private function findInConversation(Conversation $conv, string $id): ?Message
    {
        try {
            $message = $this->em->getRepository(Message::class)->findOneBy(['id' => Uuid::fromString($id), 'conversation' => $conv]);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $message;
    }

    private function findOwn(User $me, string $id): ?Message
    {
        try {
            $message = $this->em->getRepository(Message::class)->findOneBy([
                'id' => Uuid::fromString($id),
                'sender' => $me,
                'deletedAt' => null,
            ]);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $message;
    }

    /** Aprire una conversazione rende letti i messaggi dell'altro. */
    private function markRead(Conversation $conv, User $other, User $me): void
    {
        $this->em->createQuery(
            'UPDATE App\Entity\Message m SET m.readAt = :now'
            .' WHERE m.conversation = :conv AND m.sender = :other AND m.readAt IS NULL'
        )->setParameter('now', new \DateTimeImmutable())->setParameter('conv', $conv)->setParameter('other', $other)
            ->execute();

        // Leggere la chat cancella anche l'avviso relativo ai messaggi di quella persona.
        $this->em->getConnection()->executeStatement(
            'UPDATE "Notification" SET "readAt" = :now'
            .' WHERE "recipientId" = :me AND "actorId" = :other AND type = :type AND "readAt" IS NULL',
            [
                'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                'me' => $me->getId()->toRfc4122(),
                'other' => $other->getId()->toRfc4122(),
                'type' => 'message',
            ],
        );
    }
}
