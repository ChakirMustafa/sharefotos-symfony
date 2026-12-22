<?php

declare(strict_types=1);

namespace App\Controller;

use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicazioni per i motori di ricerca: l'area riservata e le API non vanno
 * indicizzate. Rispecchia `GET /robots.txt` di src/routes/global.ts.
 */
final class RobotsController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.url%')]
        private readonly string $appUrl,
    ) {
    }

    #[Route('/robots.txt', name: 'app_robots')]
    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Allow: /'];

        foreach (array_keys(AppExtension::LOCALES) as $locale) {
            $lines[] = 'Disallow: /'.$locale.'/app';
            $lines[] = 'Disallow: /'.$locale.'/login';
        }

        $lines[] = 'Disallow: /api';
        $lines[] = 'Disallow: /media';
        $lines[] = 'Sitemap: '.rtrim($this->appUrl, '/').'/sitemap.xml';

        return new Response(implode("\n", $lines)."\n", Response::HTTP_OK, ['Content-Type' => 'text/plain']);
    }
}
