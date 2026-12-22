<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pagine legali: note legali, informativa sulla privacy e condizioni d'uso.
 * Rispecchia le rotte `GET /imprint`, `/privacy` e `/terms` di
 * src/routes/site.ts (vista legal() di src/views/site.ts).
 */
final class LegalController extends AbstractController
{
    /** Sezioni tradotte di ciascuna pagina informativa. */
    private const SECTIONS = [
        'privacy' => ['data', 'ai', 'visibility', 'rights'],
        'terms' => ['own', 'feedback', 'authentic', 'moderation', 'ai'],
    ];

    #[Route(
        '/{_locale}/imprint',
        name: 'app_imprint',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function imprint(ViewContext $ctx): Response
    {
        return $this->render('page/legal.html.twig', $this->context($ctx, 'imprint'));
    }

    #[Route(
        '/{_locale}/privacy',
        name: 'app_privacy',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function privacy(ViewContext $ctx): Response
    {
        return $this->render('page/legal.html.twig', $this->context($ctx, 'privacy'));
    }

    #[Route(
        '/{_locale}/terms',
        name: 'app_terms',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function terms(ViewContext $ctx): Response
    {
        return $this->render('page/legal.html.twig', $this->context($ctx, 'terms'));
    }

    /**
     * @return array<string, mixed>
     */
    private function context(ViewContext $ctx, string $page): array
    {
        return [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'page' => $page,
            'sections' => self::SECTIONS[$page] ?? [],
        ];
    }
}
