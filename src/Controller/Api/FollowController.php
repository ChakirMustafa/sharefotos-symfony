<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Follow;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Segui/smetti di seguire un utente: un tocco attiva, il successivo disattiva.
 */
final class FollowController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/users/{username}/follow', name: 'api_follow', methods: ['POST'])]
    public function follow(string $username): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $target = $this->users->findByUsername($username)[0] ?? null;
        if (!$target instanceof User) {
            return $this->json(['error' => 'not found'], 404);
        }
        if ($target->getId()->equals($me->getId())) {
            return $this->json(['error' => 'self'], 400);
        }

        $existing = $this->em->getRepository(Follow::class)->findOneBy(['follower' => $me, 'followed' => $target]);
        if (null !== $existing) {
            $this->em->remove($existing);
        } else {
            $this->em->persist((new Follow())->setFollower($me)->setFollowed($target));
        }
        $this->em->flush();

        $followers = (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM "Follow" WHERE "followedId" = :id',
            ['id' => $target->getId()->toRfc4122()],
        );

        return $this->json(['following' => null === $existing, 'followers' => $followers]);
    }
}
