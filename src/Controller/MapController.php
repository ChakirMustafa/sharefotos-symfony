<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ViewContext;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mappa dei fotospot: le foto pubbliche con coordinate, filtrabili per genere.
 * Rispecchia `GET /map` di src/routes/site.ts (vista map() di src/views/site.ts).
 */
final class MapController extends AbstractController
{
    #[Route(
        '/{_locale}/map',
        name: 'app_map',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Request $request, ViewContext $ctx): Response
    {
        $genre = $request->query->get('genre');
        $photo = $request->query->get('photo');

        return $this->render('page/map.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'genre' => \is_string($genre) && \in_array($genre, AppExtension::GENRES, true) ? $genre : null,
            // Foto su cui centrare la mappa, quando si arriva dalla pagina di una foto
            'focus' => \is_string($photo) ? $photo : '',
        ]);
    }
}
