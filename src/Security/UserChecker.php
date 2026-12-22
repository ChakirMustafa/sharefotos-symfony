<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Impedisce l'accesso agli account bloccati: la verifica avviene sia al login
 * sia a ogni richiesta (user_checker_on_refresh), cosi' un utente bloccato
 * mentre e' connesso viene disconnesso al primo caricamento successivo.
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }
        if (null !== $user->getBlockedAt()) {
            throw new CustomUserMessageAccountStatusException('login.blocked');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
