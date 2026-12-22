<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Portfolio dell'autore: selezione ordinata delle proprie foto pubbliche,
 * entro il limite del piano. Rispecchia src/services/portfolio.ts.
 */
final class Portfolio
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
    ) {
    }

    /** Quante foto puo' contenere il portfolio di questo piano. */
    public function limit(User $user): int
    {
        return (int) (AppExtension::FEATURES[AppExtension::planOf($user)]['portfolio_photos'] ?? 0);
    }

    /** Foto scelte, nell'ordine deciso dall'autore. */
    public function photosOf(User $user): array
    {
        return $this->photos->portfolioPhotos($user);
    }

    /**
     * Salva la selezione mantenendo l'ordine scelto: solo foto proprie e
     * pubbliche, fino al limite del piano. Restituisce quante ne ha salvate.
     *
     * @param array<array-key, mixed> $ids
     */
    public function select(User $user, array $ids): int
    {
        $limit = $this->limit($user);
        $strings = array_values(array_filter($ids, static fn (mixed $id): bool => \is_string($id) && '' !== $id));
        $own = $this->ownPublicIds($user, $strings);

        $chosen = [];
        $seen = [];
        foreach ($strings as $id) {
            if (isset($seen[$id]) || !isset($own[$id])) {
                continue;
            }
            $seen[$id] = true;
            $chosen[] = $id;
            if (\count($chosen) >= $limit) {
                break;
            }
        }

        $this->em->createQuery('UPDATE App\Entity\Photo p SET p.portfolioPos = NULL WHERE p.user = :user')
            ->setParameter('user', $user)->execute();
        foreach ($chosen as $i => $id) {
            $this->em->createQuery('UPDATE App\Entity\Photo p SET p.portfolioPos = :pos WHERE p.id = :id')
                ->setParameter('pos', $i)->setParameter('id', Uuid::fromString($id))->execute();
        }

        return \count($chosen);
    }

    /**
     * Insieme degli id scelti che appartengono all'utente e sono pubblici.
     *
     * @param list<string> $ids
     *
     * @return array<string, true>
     */
    private function ownPublicIds(User $user, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach ($this->photos->byIds($ids, 200) as $photo) {
            \assert($photo instanceof Photo);
            if ($photo->getUser()->getId()->equals($user->getId())) {
                $out[$photo->getId()->toRfc4122()] = true;
            }
        }

        return $out;
    }
}
