<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Photo;
use App\Entity\SavedPhoto;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Salvataggio di una foto nel proprio elenco: un tocco aggiunge, il successivo
 * rimuove.
 */
final class SaveController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/photos/{id}/save', name: 'api_save', methods: ['POST'])]
    public function save(string $id): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $photo = $this->findPhoto($id);
        if (null === $photo || !$this->visible($photo, $me)) {
            return $this->json(['error' => 'not found'], 404);
        }

        $existing = $this->em->getRepository(SavedPhoto::class)->findOneBy(['user' => $me, 'photo' => $photo]);
        if (null !== $existing) {
            $this->em->remove($existing);
        } else {
            $this->em->persist((new SavedPhoto())->setUser($me)->setPhoto($photo));
        }
        $this->em->flush();

        return $this->json(['saved' => null === $existing]);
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
