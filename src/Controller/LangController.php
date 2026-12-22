<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Cambia la lingua e resta sulla stessa pagina. E' il porting di `/lang/:code`
 * di src/routes/global.ts: aggiorna il cookie `si_lang`, la preferenza salvata
 * sull'utente e reindirizza alla stessa pagina tradotta.
 */
final class LangController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/lang/{locale}', name: 'app_lang')]
    public function switch(string $locale, Request $request, Security $security): RedirectResponse
    {
        if (!\array_key_exists($locale, AppExtension::LOCALES)) {
            throw $this->createNotFoundException();
        }

        $to = (string) $request->query->get('to', '/');
        if ('' === $to || '/' !== $to[0] || str_starts_with($to, '//')) {
            $to = '/';
        }

        $user = $security->getUser();
        if ($user instanceof User && $user->getLocale() !== $locale) {
            $user->setLocale($locale);
            $this->em->flush();
        }

        $response = new RedirectResponse($this->withLocale($to, $locale));
        $response->headers->setCookie(new Cookie(
            name: 'si_lang',
            value: $locale,
            expire: time() + 365 * 86400,
            path: '/',
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        ));

        return $response;
    }

    /** Sostituisce il primo segmento di lingua con quella scelta. */
    private function withLocale(string $path, string $locale): string
    {
        $stripped = preg_replace('#^/[a-z]{2}(?=/|$)#', '', $path);

        return '/'.$locale.(string) $stripped;
    }
}
