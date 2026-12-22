<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Controlla il token CSRF delle chiamate API di scrittura (`POST /api/...`).
 *
 * Il token e' lo stesso esposto in `meta[name="api-token"]` e usato dai form del
 * login (`form_login` con id token `api`): i Web Component lo inviano
 * nell'header `X-CSRF-Token`. La verifica avviene dopo il firewall (priorita'
 * inferiore a 8), cosi' una richiesta anonima riceve prima il 401 che riporta
 * al login e solo gli utenti autenticati senza token valido ottengono il 403.
 */
final class ApiCsrfSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 0]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if ('POST' !== $request->getMethod() || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $value = (string) $request->headers->get('X-CSRF-Token', '');
        if ($this->csrf->isTokenValid(new CsrfToken('api', $value))) {
            return;
        }

        // `error.csrf` e `error.bad_request` non esistono nel catalogo: si usa
        // il messaggio generico, gia' tradotto in tutte le lingue.
        $event->setResponse(new JsonResponse(['error' => $this->translator->trans('error.generic')], 403));
    }
}
