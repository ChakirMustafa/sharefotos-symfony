<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\Academy;
use App\Repository\ChallengeRepository;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mappa del sito in formato XML: ogni percorso viene elencato per tutte le
 * lingue, con i collegamenti alternativi (hreflang). Rispecchia
 * `GET /sitemap.xml` di src/routes/global.ts.
 */
final class SitemapController extends AbstractController
{
    /** Pagine fisse della vetrina. */
    private const PAGES = [
        '/', '/features', '/explore', '/map', '/ai-coach', '/challenges',
        '/academy', '/pricing', '/privacy', '/terms', '/imprint', '/candidates', '/top',
    ];

    public function __construct(
        #[Autowire('%app.url%')]
        private readonly string $appUrl,
    ) {
    }

    #[Route('/sitemap.xml', name: 'app_sitemap')]
    public function sitemap(
        Academy $academy,
        ChallengeRepository $challenges,
        UserRepository $users,
        PhotoRepository $photos,
    ): Response {
        $paths = self::PAGES;

        foreach ($academy->slugs() as $slug) {
            $paths[] = '/academy/'.$slug;
        }
        foreach ($challenges->slugs() as $slug) {
            $paths[] = '/challenges/'.$slug;
        }
        foreach ($users->topAuthors(1000) as $author) {
            $paths[] = '/u/'.$author['user']->getUsername();
        }
        foreach ($users->portfolioUsernames() as $username) {
            $paths[] = '/portfolio/'.$username;
        }
        foreach ($photos->publicFeed(limit: 5000) as $photo) {
            $paths[] = '/p/'.$photo->getId()->toRfc4122();
        }

        $locales = array_keys(AppExtension::LOCALES);
        $base = rtrim($this->appUrl, '/');

        $urls = [];
        foreach ($paths as $path) {
            $alternates = '';
            foreach ($locales as $locale) {
                $alternates .= sprintf(
                    '<xhtml:link rel="alternate" hreflang="%s" href="%s"/>',
                    $locale,
                    $this->xml($base.'/'.$locale.$path),
                );
            }
            foreach ($locales as $locale) {
                $urls[] = sprintf(
                    '<url><loc>%s</loc>%s</url>',
                    $this->xml($base.'/'.$locale.$path),
                    $alternates,
                );
            }
        }

        $body = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            .implode("\n", $urls)
            ."\n</urlset>";

        return new Response($body, Response::HTTP_OK, ['Content-Type' => 'application/xml']);
    }

    /** Protegge i caratteri riservati dell'XML negli indirizzi. */
    private function xml(string $value): string
    {
        return htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}
