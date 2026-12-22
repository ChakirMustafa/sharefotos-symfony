<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Event;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Registro degli eventi (metriche di prodotto). Rispecchia src/services/tracker.ts.
 */
final class Tracker
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Registra un evento con dati liberi allegati.
     *
     * @param array<string, mixed> $props
     */
    public function track(string $name, ?User $user = null, array $props = []): void
    {
        $event = (new Event())->setName($name)->setUser($user);
        if ([] !== $props) {
            $event->setProps($props);
        }
        $this->em->persist($event);
        $this->em->flush();
    }
}
