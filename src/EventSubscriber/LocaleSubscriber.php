<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Twig\AppExtension;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sceglie la lingua della richiesta: prima il segmento `_locale` dell'URL
 * (impostato dal routing), poi il cookie `si_lang`, poi la lingua salvata sul
 * profilo, infine l'italiano. Rispecchia la negoziazione del progetto Node.
 */
final class LocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly string $defaultLocale = 'de',
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Dopo il firewall, cosi' l'utente autenticato e' gia' disponibile.
        return [KernelEvents::REQUEST => ['onKernelRequest', 5]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if ($request->attributes->has('_locale')) {
            return;
        }

        $candidate = $request->cookies->get('si_lang');
        if (!\is_string($candidate) || !\array_key_exists($candidate, AppExtension::LOCALES)) {
            $user = $this->security->getUser();
            $candidate = $user instanceof User ? $user->getLocale() : null;
        }
        $request->setLocale(\is_string($candidate) && \array_key_exists($candidate, AppExtension::LOCALES) ? $candidate : $this->defaultLocale);
    }
}
