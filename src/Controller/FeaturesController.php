<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\Features;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pagina "Funzioni": cinque schede che spiegano cosa fa la piattaforma, con i
 * numeri presi dai limiti dei piani. Rispecchia `GET /features` di
 * src/routes/site.ts (vista features() di src/views/features.ts).
 */
final class FeaturesController extends AbstractController
{
    #[Route(
        '/{_locale}/features',
        name: 'app_features',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        return $this->render('page/features.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'tabs' => Features::TABS,
        ]);
    }
}
