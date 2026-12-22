<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Entity\Photo;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Notifiche interne: mai verso se stesso, con anti-intasamento per reazioni e
 * messaggi. Rispecchia src/services/notifier.ts (senza invio e-mail).
 */
final class Notifier
{
    /** Tipi che restano solo nell'app, mai per e-mail. */
    private const NO_EMAIL = ['message', 'extra_post'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function notify(?User $recipient, string $type, ?User $actor = null, ?Photo $photo = null, ?string $detail = null): void
    {
        if (null === $recipient) {
            return;
        }
        if (null !== $actor && $actor->getId()->equals($recipient->getId())) {
            return;
        }
        // Alternare una reazione non deve inondare la casella
        if ('reaction' === $type && $this->recentExists($recipient, $type, $actor, $photo)) {
            return;
        }
        // Basta un avviso non letto per ogni interlocutore
        if ('message' === $type && $this->unreadFrom($recipient, $type, $actor)) {
            return;
        }

        $notification = (new Notification())
            ->setRecipient($recipient)
            ->setType($type)
            ->setActor($actor)
            ->setPhoto($photo);
        if (null !== $detail) {
            $notification->setDetail(mb_substr($detail, 0, 300));
        }
        $this->em->persist($notification);
        $this->em->flush();
    }

    /** Avvisi non letti per il badge. */
    public function unread(User $user): int
    {
        return $this->em->getRepository(Notification::class)->count(['recipient' => $user, 'readAt' => null]);
    }

    /** Una nuova foto pubblica raggiunge chi segue l'autore e chi ne e' seguito. */
    public function notifyNetwork(User $author, Photo $photo): void
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT "followerId" AS a, "followedId" AS b FROM "Follow" WHERE "followedId" = :id OR "followerId" = :id',
            ['id' => $author->getId()->toRfc4122()],
        );
        $ids = [];
        foreach ($rows as $row) {
            $ids[$row['a'] === $author->getId()->toRfc4122() ? $row['b'] : $row['a']] = true;
        }
        if (!$ids) {
            return;
        }
        $users = $this->em->getRepository(User::class)->findBy(['id' => array_map('Symfony\\Component\\Uid\\Uuid::fromString', array_keys($ids))]);
        foreach ($users as $recipient) {
            $this->notify($recipient, 'post', $author, $photo);
        }
    }

    private function recentExists(User $recipient, string $type, ?User $actor, ?Photo $photo): bool
    {
        return $this->em->getRepository(Notification::class)->count([
            'recipient' => $recipient,
            'type' => $type,
            'actor' => $actor,
            'photo' => $photo,
            'createdAt' => new \DateTimeImmutable('-1 hour'),
        ]) > 0;
    }

    /** Vero se c'e' gia' un avviso non letto di questo tipo da questo interlocutore. */
    private function unreadFrom(User $recipient, string $type, ?User $actor): bool
    {
        return $this->em->getRepository(Notification::class)->count([
            'recipient' => $recipient,
            'type' => $type,
            'actor' => $actor,
            'readAt' => null,
        ]) > 0;
    }
}
