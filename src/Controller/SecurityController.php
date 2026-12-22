<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/**
 * Accesso e uscita. Il POST del modulo e' gestito dal firewall (`check_path`;
 * token CSRF condiviso `api`); il controller serve la pagina e ne riporta gli
 * errori. La firma della rotta ha una lingua predefinita perche' il firewall e
 * l'entry point la generano senza conoscerla.
 */
final class SecurityController extends AbstractController
{
    #[Route(
        '/{_locale}/login',
        name: 'app_login',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function login(Request $request, ViewContext $ctx): Response
    {
        if ($ctx->user()) {
            return $this->redirectToRoute('app_feed', ['_locale' => $request->getLocale()]);
        }

        $session = $request->getSession();
        $error = null;
        $failure = $session->get('_security.main.error');
        if ($failure) {
            $session->remove('_security.main.error');
            $error = $failure instanceof CustomUserMessageAccountStatusException ? $failure->getMessageKey() : 'login.error';
        }

        return $this->render('page/login.html.twig', [
            'email' => (string) $request->query->get('email', ''),
            'error' => $error,
            'next' => (string) $request->query->get('next', ''),
        ]);
    }

    /** Il firewall intercetta il POST prima che questa azione venga raggiunta. */
    #[Route(
        '/{_locale}/logout',
        name: 'app_logout',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function logout(): Response
    {
        return $this->redirectToRoute('app_root');
    }
}
