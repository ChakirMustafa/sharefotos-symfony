<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\LicenseRequest;
use App\Entity\Photo;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Richieste di licenza su una fotografia: il visitatore chiede all'autore di
 * poterne usare l'immagine, indicando l'uso previsto. E' il porting di
 * requestLicense() di src/services/rights.ts.
 */
final class Rights
{
    /** Quante richieste puo' inviare una stessa persona in un giorno. */
    private const DAILY_LIMIT = 10;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Registra una richiesta e restituisce la chiave dell'errore, oppure null
     * quando la richiesta e' stata accettata.
     */
    public function request(User $user, Photo $photo, string $usage, string $message): ?string
    {
        $message = trim($message);

        if ($photo->getUser()->getId()->equals($user->getId()) || 'CC0' === $photo->getLicense()) {
            return 'license.error.closed';
        }
        if (!\in_array($usage, AppExtension::LICENSE_USES, true)) {
            return 'license.error.usage';
        }
        $length = mb_strlen($message);
        if ($length < 10 || $length > 1500) {
            return 'license.error.message';
        }

        $recent = (int) $this->em->createQueryBuilder()
            ->select('COUNT(l.id)')
            ->from(LicenseRequest::class, 'l')
            ->andWhere('l.user = :user')
            ->andWhere('l.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('since', new \DateTimeImmutable('-1 day'))
            ->getQuery()->getSingleScalarResult();
        if ($recent >= self::DAILY_LIMIT) {
            return 'license.error.limit';
        }

        $request = (new LicenseRequest())
            ->setPhoto($photo)
            ->setUser($user)
            ->setUsage($usage)
            ->setMessage($message);

        $this->em->persist($request);
        $this->em->flush();

        return null;
    }
}
