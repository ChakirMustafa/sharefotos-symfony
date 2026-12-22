<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Photo;
use App\Entity\Reaction;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Reazioni alle foto: toccare di nuovo la stessa reazione la toglie, una
 * reazione diversa sostituisce la precedente.
 */
final class ReactionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/photos/{id}/react', name: 'api_react', methods: ['POST'])]
    public function react(string $id, Request $request): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $data = json_decode($request->getContent(), true);
        $kind = \is_array($data) ? ($data['kind'] ?? null) : null;
        if (!\is_string($kind) || !\array_key_exists($kind, AppExtension::REACTIONS)) {
            return $this->json(['error' => 'invalid kind'], 400);
        }

        $photo = $this->findPhoto($id);
        if (null === $photo || !$this->visible($photo, $me)) {
            return $this->json(['error' => 'not found'], 404);
        }

        $existing = $this->em->getRepository(Reaction::class)->findOneBy(['user' => $me, 'photo' => $photo]);
        $mine = $kind;
        if (null !== $existing && $existing->getKind() === $kind) {
            $this->em->remove($existing);
            $mine = null;
        } elseif (null !== $existing) {
            $existing->setKind($kind);
        } else {
            $this->em->persist((new Reaction())->setUser($me)->setPhoto($photo)->setKind($kind));
        }
        $this->em->flush();

        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT kind, COUNT(*) AS c FROM "Reaction" WHERE "photoId" = :id GROUP BY kind ORDER BY c DESC',
            ['id' => $photo->getId()->toRfc4122()],
        );
        $total = 0;
        foreach ($rows as $row) {
            $total += (int) $row['c'];
        }
        $top = array_map(static fn (array $row): string => (string) $row['kind'], \array_slice($rows, 0, 3));

        // L'economia della luce non e' ancora portata in Symfony: forma invariata,
        // guadagno a zero.
        return $this->json([
            'mine' => $mine,
            'total' => $total,
            'top' => $top,
            'light' => ['gained' => 0, 'balance' => $me->getLight(), 'streak' => $me->getStreak()],
        ]);
    }

    private function findPhoto(string $id): ?Photo
    {
        try {
            return $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Pubblica (visibile a tutti) oppure di proprieta' dell'utente corrente. */
    private function visible(Photo $photo, User $me): bool
    {
        if ($photo->getUser()->getId()->equals($me->getId())) {
            return true;
        }

        return 'PUBLIC' === $photo->getVisibility() && !$photo->isHidden() && null === $photo->getUser()->getBlockedAt();
    }
}
