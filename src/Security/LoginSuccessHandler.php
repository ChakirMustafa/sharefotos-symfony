<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/**
 * Dopo il login riporta l'utente alla pagina richiesta (`next`, sempre un
 * percorso interno) oppure al feed nella lingua corrente. Sostituisce il
 * parametro `default_target_path`, che non puo' contenere il segnaposto
 * {_locale} delle rotte localizzate.
 */
final class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $next = $request->request->get('next') ?? $request->query->get('next');
        if (\is_string($next) && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
            return new RedirectResponse($next);
        }

        return new RedirectResponse($this->urlGenerator->generate('app_feed', ['_locale' => $request->getLocale()]));
    }
}
