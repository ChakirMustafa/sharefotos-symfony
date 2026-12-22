<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Candidate;
use App\Service\ViewContext;
use App\Service\Voting;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Concorso fotografico lato vetrina: elenco delle candidature e classifica.
 * Rispecchia `GET /candidates` e `GET /top` di src/routes/voting.ts (viste
 * candidates() e top() di src/views/voting.ts).
 */
final class VotingController extends AbstractController
{
    public function __construct(private readonly Voting $voting)
    {
    }

    #[Route(
        '/{_locale}/candidates',
        name: 'app_candidates',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function candidates(Request $request, ViewContext $ctx): Response
    {
        $genre = $request->query->get('genre');
        if (!\is_string($genre) || !\in_array($genre, AppExtension::GENRES, true)) {
            $genre = null;
        }
        $page = max(1, (int) $request->query->get('page', 1));

        $rows = $this->voting->recent($page, $genre);
        $list = \array_slice($rows, 0, Voting::PAGE);

        return $this->render('page/candidates.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'list' => $list,
            'voted' => $this->voting->votedBy($ctx->user(), array_map(static fn (Candidate $c): string => $c->getId()->toRfc4122(), $list)),
            'genre' => $genre,
            'page' => $page,
            'more' => \count($rows) > Voting::PAGE,
        ]);
    }

    #[Route(
        '/{_locale}/top',
        name: 'app_top',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function top(ViewContext $ctx): Response
    {
        $rows = $this->voting->top(50);

        return $this->render('page/top.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'rows' => $rows,
            'voted' => $this->voting->votedBy($ctx->user(), array_map(static fn (array $r): string => $r['candidate']->getId()->toRfc4122(), $rows)),
        ]);
    }
}
