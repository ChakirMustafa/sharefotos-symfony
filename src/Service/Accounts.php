<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Photo;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Account: eliminazione di una foto o dell'intero profilo e esportazione GDPR
 * di tutto cio' che riguarda un utente. Rispecchia src/services/accounts.ts.
 *
 * Le righe del database spariscono in cascata; sul disco vanno rimossi solo i
 * file delle immagini.
 */
final class Accounts
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ImageStore $images,
        private readonly Voting $voting,
    ) {
    }

    /** Elimina una foto e i suoi file immagine. */
    public function deletePhoto(Photo $photo): void
    {
        $key = $photo->getStorageKey();
        $this->em->remove($photo);
        $this->em->flush();
        $this->images->remove($key);
    }

    /** Elimina l'utente con tutti i suoi contenuti e i file immagine. */
    public function deleteUser(User $user): void
    {
        $photoKeys = $this->em->getConnection()->fetchFirstColumn(
            'SELECT "storageKey" FROM "Photo" WHERE "userId" = :id',
            ['id' => $user->getId()->toRfc4122()],
        );
        $avatarKey = $user->getAvatarKey();

        $this->em->remove($user);
        $this->em->flush();

        if (null !== $avatarKey) {
            $this->images->remove($avatarKey);
        }
        $this->voting->recount();
        foreach ($photoKeys as $key) {
            $this->images->remove((string) $key);
        }
    }

    /**
     * Esportazione GDPR di tutto cio' che riguarda l'utente.
     *
     * @return array<string, mixed>
     */
    public function exportData(User $user): array
    {
        $id = $user->getId()->toRfc4122();

        return [
            'exportedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'profile' => [
                'id' => $id,
                'email' => $user->getEmail(),
                'username' => $user->getUsername(),
                'name' => $user->getName(),
                'bio' => $user->getBio(),
                'headline' => $user->getHeadline(),
                'city' => $user->getCity(),
                'website' => $user->getWebsite(),
                'contactEmail' => $user->getContactEmail(),
                'genres' => array_values(array_filter(array_map('trim', explode(',', $user->getGenres())))),
                'level' => $user->getLevel(),
                'plan' => $user->getPlan(),
                'locale' => $user->getLocale(),
                'createdAt' => $user->getCreatedAt(),
            ],
            'photos' => $this->rows('SELECT p FROM App\Entity\Photo p WHERE p.user = :user', ['user' => $user]),
            'analyses' => $this->rows('SELECT a FROM App\Entity\Analysis a WHERE a.user = :user', ['user' => $user]),
            'exercises' => $this->rows('SELECT e FROM App\Entity\Exercise e WHERE e.user = :user', ['user' => $user]),
            'comments' => $this->rows('SELECT c FROM App\Entity\Comment c WHERE c.user = :user', ['user' => $user]),
            'series' => $this->rows('SELECT s FROM App\Entity\Series s WHERE s.user = :user', ['user' => $user]),
            'coachPlans' => $this->rows('SELECT c FROM App\Entity\CoachPlan c WHERE c.user = :user', ['user' => $user]),
            'candidates' => $this->rows('SELECT c FROM App\Entity\Candidate c WHERE c.proposer = :user', ['user' => $user]),
            'votes' => $this->rows('SELECT v FROM App\Entity\Vote v WHERE v.user = :user', ['user' => $user]),
            'licenseRequests' => $this->rows('SELECT l FROM App\Entity\LicenseRequest l WHERE l.user = :user OR l.photo IN (SELECT p FROM App\Entity\Photo p WHERE p.user = :user)', ['user' => $user]),
            'friendRequests' => $this->rows('SELECT f FROM App\Entity\FriendRequest f WHERE f.from = :user OR f.to = :user', ['user' => $user]),
            'messages' => $this->rows('SELECT m.body AS body, m.createdAt AS createdAt, m.conversation AS conversationId FROM App\Entity\Message m WHERE m.sender = :user', ['user' => $user]),
            'supportRequests' => $this->rows('SELECT t.number AS number, t.subject AS subject, t.category AS category, t.status AS status, t.createdAt AS createdAt FROM App\Entity\SupportTicket t WHERE t.user = :user', ['user' => $user]),
            'light' => [
                'balance' => $user->getLight(),
                'streak' => $user->getStreak(),
                'streakBest' => $user->getStreakBest(),
                'history' => $this->rows('SELECT l.amount AS amount, l.reason AS reason, l.day AS day, l.createdAt AS createdAt FROM App\Entity\LightEntry l WHERE l.user = :user', ['user' => $user]),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $dql, array $params): array
    {
        $query = $this->em->createQuery($dql);
        foreach ($params as $name => $value) {
            $query->setParameter($name, $value);
        }

        return $query->getArrayResult();
    }
}
