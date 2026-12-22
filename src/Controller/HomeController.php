<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ChallengeRepository;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vetrina pubblica: hero, galleria delle foto migliori, sfida della settimana e
 * autori piu' attivi. Porting di home() di src/views/site.ts.
 */
final class HomeController extends AbstractController
{
    #[Route('/{_locale}', name: 'app_home', requirements: ['_locale' => '%app.locales_regex%'])]
    public function index(
        PhotoRepository $photos,
        ChallengeRepository $challenges,
        UserRepository $users,
        FeedBuilder $feed,
        ViewContext $ctx,
    ): Response {
        return $this->render('page/home.html.twig', [
            'live' => $feed->build($photos->publicFeed(order: 'popular', limit: 12), $ctx->user()),
            'active' => $challenges->active(),
            'authors' => $users->topAuthors(6),
        ]);
    }
}
