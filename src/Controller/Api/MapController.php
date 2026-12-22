<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Photo;
use App\Repository\PhotoRepository;
use App\Twig\AppExtension;
use IntlDateFormatter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Punti della mappa: le foto pubbliche con coordinate, in formato JSON.
 * Rispecchia `GET /api/map` di src/routes/api.ts (funzione pins() di
 * src/services/places.ts).
 */
final class MapController extends AbstractController
{
    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly AppExtension $app,
    ) {
    }

    #[Route('/api/map', name: 'api_map', methods: ['GET'])]
    public function pins(Request $request): JsonResponse
    {
        $lang = $request->query->get('lang');
        if (!\is_string($lang) || !\array_key_exists($lang, AppExtension::LOCALES)) {
            $lang = $request->getLocale();
        }
        $genre = $request->query->get('genre');
        if (!\is_string($genre) || !\in_array($genre, AppExtension::GENRES, true)) {
            $genre = null;
        }

        // Gli orari EXIF sono ora locale della camera: stessa formattazione usata al caricamento
        $fmt = new IntlDateFormatter($lang, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT, null, null, 'd MMM y, HH:mm');

        $pins = [];
        foreach ($this->photos->pins($genre) as $p) {
            $pins[] = [
                'id' => $p->getId()->toRfc4122(),
                'img' => $this->app->mediaUrl($p, 'thumb'),
                'title' => $p->getTitle(),
                'genre' => $p->getGenre(),
                'lat' => $p->getLat(),
                'lng' => $p->getLng(),
                'exact' => $p->isGeoExact(),
                'place' => $p->getPlace(),
                'w' => $p->getWidth(),
                'h' => $p->getHeight(),
                'by' => $p->getUser()->getName(),
                'username' => $p->getUser()->getUsername(),
                'taken' => $this->taken($p, $fmt),
            ];
        }

        $response = $this->json(['pins' => $pins]);
        $response->headers->set('Cache-Control', 'public, max-age=60');

        return $response;
    }

    private function taken(Photo $p, IntlDateFormatter $fmt): ?string
    {
        $at = $p->getExif()['takenAt'] ?? null;
        if (!\is_string($at) || false === ($ts = strtotime($at))) {
            return null;
        }

        return (string) $fmt->format($ts);
    }
}
