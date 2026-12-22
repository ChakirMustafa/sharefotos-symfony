<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\ChallengeRepository;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Service\Critiques;
use App\Service\Feed\FeedBuilder;
use App\Service\Feed\FeedItem;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Feed dell'area autenticata: "Per te", "Seguiti" e "Accogli".
 * Rispecchia `GET /` e `GET /feed/:tab/:page` di src/routes/app.ts, con la
 * classifica "Per te" trasparente di src/services/feed.ts.
 */
#[IsGranted('ROLE_USER')]
final class FeedController extends AbstractController
{
    /** Foto caricate per il ricalcolo della classifica "Per te". */
    private const CANDIDATES = 200;

    /** Dimensione di una pagina di feed, condivisa con il progetto Node. */
    public const PAGE = 8;

    private const TABS = ['foryou', 'following', 'welcome'];

    public function __construct(private readonly Critiques $critiques)
    {
    }

    #[Route(
        '/{_locale}/app',
        name: 'app_feed',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(
        Request $request,
        PhotoRepository $photos,
        UserRepository $users,
        ChallengeRepository $challenges,
        FeedBuilder $feed,
        ViewContext $ctx,
    ): Response {
        $me = $ctx->user();
        \assert(null !== $me);
        $tab = $this->tab((string) $request->query->get('tab', ''));
        $welcome = $this->welcomePhotos($photos, $me);

        return $this->render('page/feed.html.twig', [
            'tab' => $tab,
            'page' => 1,
            'items' => $this->items($tab, 1, $photos, $feed, $me),
            'welcome' => '1' === $request->query->get('welcome'),
            'welcome_count' => \count($welcome),
            'active' => $challenges->active(),
            'suggestions' => $users->suggestions(5, $me),
            'queue' => $this->critiques->queue($me, 3),
            'page_size' => self::PAGE,
        ]);
    }

    /** Pagina successiva del feed, caricata in modo differito da `<si-more>`. */
    #[Route(
        '/{_locale}/app/feed/{tab}/{page}',
        name: 'app_feed_page',
        requirements: ['_locale' => '%app.locales_regex%', 'page' => '\d+'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function page(
        string $tab,
        int $page,
        PhotoRepository $photos,
        FeedBuilder $feed,
        ViewContext $ctx,
    ): Response {
        $me = $ctx->user();
        \assert(null !== $me);
        $tab = $this->tab($tab);

        return $this->render('page/_feed_items.html.twig', [
            'tab' => $tab,
            'page' => $page,
            'items' => $this->items($tab, max(1, $page), $photos, $feed, $me),
            'page_size' => self::PAGE,
        ]);
    }

    private function tab(string $tab): string
    {
        return \in_array($tab, self::TABS, true) ? $tab : 'foryou';
    }

    /**
     * @return list<FeedItem>
     */
    private function items(string $tab, int $page, PhotoRepository $photos, FeedBuilder $feed, User $me): array
    {
        return match ($tab) {
            'following' => $feed->build(
                $photos->publicFeed(followingOf: $me->getId()->toRfc4122(), limit: self::PAGE, offset: ($page - 1) * self::PAGE),
                $me,
            ),
            'welcome' => 1 === $page
                ? array_map(
                    static fn (FeedItem $i): FeedItem => self::flag($i, welcome: true),
                    $feed->build($this->welcomePhotos($photos, $me), $me),
                )
                : [],
            default => $this->forYou($page, $photos, $feed, $me),
        };
    }

    /**
     * Classifica "Per te": freschezza, reazioni, commenti, genere preferito,
     * autori seguiti e critiche aperte. Le foto in vetrina aprono la prima
     * pagina e sono etichettate.
     *
     * @return list<FeedItem>
     */
    private function forYou(int $page, PhotoRepository $photos, FeedBuilder $feed, User $me): array
    {
        $now = time();
        $prefs = array_filter(array_map('trim', explode(',', (string) $me->getGenres())));

        $items = $feed->build($photos->publicFeed(limit: self::CANDIDATES), $me);
        $items = array_values(array_filter(
            $items,
            static fn (FeedItem $i): bool => !$i->photo->getUser()->getId()->equals($me->getId()),
        ));
        $score = fn (FeedItem $i): float => 10 / (1 + ($now - $i->photo->getCreatedAt()->getTimestamp()) / 86400 / 3)
            + log(1 + $i->likes) * 2.5
            + log(1 + $i->comments) * 2
            + (\in_array($i->photo->getGenre(), $prefs, true) ? 4 : 0)
            + ($i->following ? 5 : 0)
            + ($i->critiqueOpen ? 1.5 : 0);
        usort($items, static fn (FeedItem $a, FeedItem $b): int => $score($b) <=> $score($a));

        $spotlights = $photos->spotlight(2);
        $spotIds = array_map(static fn ($p): string => $p->getId()->toRfc4122(), $spotlights);
        if ($spotIds) {
            $items = array_values(array_filter(
                $items,
                static fn (FeedItem $i): bool => !\in_array($i->photo->getId()->toRfc4122(), $spotIds, true),
            ));
        }

        if (!$spotIds) {
            return \array_slice($items, ($page - 1) * self::PAGE, self::PAGE);
        }
        if (1 === $page) {
            $opening = array_map(
                static fn (FeedItem $i): FeedItem => self::flag($i, spotlight: true),
                $feed->build($spotlights, $me),
            );

            return \array_slice([...$opening, ...$items], 0, self::PAGE);
        }

        $offset = ($page - 1) * self::PAGE - \count($spotIds);

        return \array_slice($items, max(0, $offset), self::PAGE);
    }

    /**
     * Foto recenti senza commenti di altri: la coda "Accogli".
     *
     * @return list<\App\Entity\Photo>
     */
    private function welcomePhotos(PhotoRepository $photos, User $me): array
    {
        return array_values(array_filter(
            $photos->welcome(24),
            static fn ($p): bool => !$p->getUser()->getId()->equals($me->getId()),
        ));
    }

    private static function flag(FeedItem $i, bool $spotlight = false, bool $welcome = false): FeedItem
    {
        return new FeedItem(
            photo: $i->photo,
            likes: $i->likes,
            top: $i->top,
            mine: $i->mine,
            comments: $i->comments,
            saved: $i->saved,
            following: $i->following,
            critiqueOpen: $i->critiqueOpen,
            spotlight: $spotlight,
            welcome: $welcome,
        );
    }
}
