<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalog\Sections;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Galleria pubblica con filtri per genere, sottocategoria, ordinamento e
 * ricerca. Rispecchia `GET /explore` di src/routes/site.ts.
 *
 * La pagina viene resa dentro il layout dell'app quando il visitatore e'
 * autenticato (con la barra laterale di Esplora) e dentro il layout della
 * vetrina altrimenti, come fa l'auto-switch di site() nel progetto Node.
 */
final class ExploreController extends AbstractController
{
    #[Route(
        '/{_locale}/explore',
        name: 'app_explore',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(
        Request $request,
        PhotoRepository $photos,
        UserRepository $users,
        FeedBuilder $feed,
        ViewContext $ctx,
    ): Response {
        $genre = (string) $request->query->get('genre', '');
        $genre = \in_array($genre, AppExtension::GENRES, true) ? $genre : null;

        $section = (string) $request->query->get('section', '');
        $section = null !== $genre && '' !== $section && Sections::isSection($genre, $section) ? $section : null;

        // Il parametro `category` dei moduli accetta "genere" o "genere:sottosezione".
        $category = (string) $request->query->get('category', '');
        if ('' !== $category) {
            $separator = strpos($category, ':');
            $categoryGenre = false === $separator ? $category : substr($category, 0, $separator);
            $categorySection = false === $separator ? '' : substr($category, $separator + 1);
            $genre = \in_array($categoryGenre, AppExtension::GENRES, true) ? $categoryGenre : null;
            $section = null !== $genre && '' !== $categorySection && Sections::isSection($genre, $categorySection) ? $categorySection : null;
        }

        $order = 'top' === $request->query->get('sort') ? 'popular' : 'recent';
        $q = trim((string) $request->query->get('q', ''));

        $items = $feed->build(
            $photos->publicFeed(genre: $genre, section: $section, q: '' === $q ? null : $q, order: $order, limit: 60),
            $ctx->user(),
        );
        $people = null === $genre ? $users->search($q, 12) : [];
        $title = null !== $genre
            ? (null !== $section ? 'section.'.$genre.'.'.$section : 'genre.'.$genre)
            : 'explore.title';

        return $this->render('page/explore.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'title' => $title,
            'explore' => ['genre' => $genre, 'section' => $section, 'order' => $order, 'q' => $q],
            'items' => $items,
            'people' => $people,
            'genre' => $genre,
            'section' => $section,
            'order' => $order,
            'q' => $q,
        ]);
    }
}
