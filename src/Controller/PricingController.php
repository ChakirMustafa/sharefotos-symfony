<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Pagina dei prezzi: i tre piani, il selettore del periodo di fatturazione e le
 * domande frequenti. Rispecchia `GET /pricing` di src/routes/site.ts (vista
 * pricing() di src/views/site.ts).
 */
final class PricingController extends AbstractController
{
    #[Route(
        '/{_locale}/pricing',
        name: 'app_pricing',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Request $request, ViewContext $ctx, RouterInterface $router): Response
    {
        return $this->render('page/pricing.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            // Vero quando si arriva dal blocco del voto, per spiegare perche' serve un piano
            'from_vote' => 'vote' === $request->query->get('from'),
            // Il modulo di acquisto compare solo quando la fatturazione e' collegata
            'checkout' => null !== $router->getRouteCollection()->get('app_plan_subscribe'),
            'faq' => ['private', 'training', 'scores', 'credits', 'delete', 'cancel'],
        ]);
    }
}
