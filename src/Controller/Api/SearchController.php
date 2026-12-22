<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Suggerimenti dal vivo per la ricerca nell'header: persone e foto.
 */
final class SearchController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PhotoRepository $photos,
        private readonly AppExtension $app,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/api/search', name: 'api_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $q = (string) $request->query->get('q', '');
        $lang = $request->query->get('lang');
        if (!\is_string($lang) || !\array_key_exists($lang, AppExtension::LOCALES)) {
            $lang = $request->getLocale();
        }
        if (mb_strlen($q) < 2) {
            return $this->json(['people' => [], 'photos' => []]);
        }

        $people = [];
        foreach ($this->users->search($q, 6) as $u) {
            $people[] = [
                'name' => $u->getName(),
                'username' => $u->getUsername(),
                'pro' => 'PRO' === $u->getPlan(),
                'avatar' => $this->avatar($u),
                'url' => $this->urlGenerator->generate('app_profile', ['username' => $u->getUsername(), '_locale' => $lang]),
            ];
        }

        $photos = [];
        foreach ($this->photos->publicFeed(q: $q, limit: 8) as $p) {
            $photos[] = [
                'title' => $p->getTitle(),
                'author' => $p->getUser()->getName(),
                'img' => $this->app->mediaUrl($p, 'thumb'),
                'url' => $this->urlGenerator->generate('app_photo', ['id' => $p->getId()->toRfc4122(), '_locale' => $lang]),
            ];
        }

        return $this->json(['people' => $people, 'photos' => $photos]);
    }

    /** Stesso markup della macro Twig `avatar` (variante `sm`). */
    private function avatar(User $u): string
    {
        $n = (strlen($u->getUsername()) % 5) + 1;
        $inner = $u->getAvatarKey()
            ? sprintf('<img src="%s" alt="" loading="lazy" decoding="async">', $this->app->avatarUrl($u))
            : $this->app->initial($u);

        return sprintf('<span class="avatar av-sm av-c%d" aria-hidden="true">%s</span>', $n, $inner);
    }
}
