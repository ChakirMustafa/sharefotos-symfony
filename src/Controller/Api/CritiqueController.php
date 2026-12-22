<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\CritiqueRequest;
use App\Service\Critiques;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Suggerimenti per chi scrive una critica: il coach propone domande su cui
 * soffermarsi, senza scrivere la critica al posto suo. Rispecchia la rotta
 * `POST /api/critiques/:id/hints` di src/routes/api.ts.
 */
final class CritiqueController extends AbstractController
{
    /** Domande generiche usate quando il coach AI non e' configurato. */
    private const HINT_KEYS = ['subject', 'light', 'edges', 'feeling'];

    public function __construct(
        private readonly Critiques $critiques,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/api/critiques/{id}/hints', name: 'api_critique_hints', methods: ['POST'])]
    public function hints(string $id): JsonResponse
    {
        $request = $this->critiques->findRequest($id);
        if (!$request instanceof CritiqueRequest) {
            return $this->json(['error' => $this->translator->trans('error.generic')], 404);
        }

        $hints = [];
        foreach (self::HINT_KEYS as $key) {
            $hints[] = $this->translator->trans('critique.hint.'.$key);
        }

        // Il coach AI non e' ancora portato in Symfony: si restituiscono i
        // suggerimenti generici, come fa il progetto Node senza chiave API.
        return $this->json(['hints' => $hints, 'ai' => false]);
    }
}
