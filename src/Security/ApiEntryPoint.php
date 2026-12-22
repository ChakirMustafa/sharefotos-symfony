<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\EntryPoint\RedirectAuthenticationEntryPoint;
use Symfony\Component\Security\Http\HttpUtils;

/**
 * Entry point del firewall `main`: le chiamate API non autenticate ricevono un
 * 401 JSON con l'URL di login, cosi' il JS puo' reindirizzare l'utente; tutte le
 * altre richieste vengono mandate alla pagina di login come al solito.
 */
final class ApiEntryPoint implements AuthenticationEntryPointInterface
{
    private readonly RedirectAuthenticationEntryPoint $login;

    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
        $this->login = new RedirectAuthenticationEntryPoint(new HttpUtils($urlGenerator), 'app_login');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (str_starts_with($request->getPathInfo(), '/api/')) {
            return new JsonResponse(['login' => $this->urlGenerator->generate('app_login', ['_locale' => $request->getLocale()])], 401);
        }

        return $this->login->start($request, $authException);
    }
}
