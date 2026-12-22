<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Candidate;
use App\Entity\User;
use App\Service\Voting;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Voto su una candidatura: `{"vote": true}` vota, `{"vote": false}` ritira.
 * Un doppio voto e' un 409 che non cambia nulla. Rispecchia
 * `POST /api/candidates/:id/vote` di src/routes/api.ts.
 */
final class VotingController extends AbstractController
{
    public function __construct(
        private readonly Voting $voting,
        private readonly Security $security,
        private readonly AppExtension $ui,
    ) {
    }

    /**
     * Prossime foto della modalita' di voto, cosi' puo' proseguire senza
     * ricaricare la pagina. Rispecchia `GET /api/candidates/queue` di
     * src/routes/api.ts.
     */
    #[Route('/api/candidates/queue', name: 'api_candidates_queue', methods: ['GET'])]
    public function queue(Request $request, TranslatorInterface $translator): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $lang = $request->query->get('lang');
        if (\is_string($lang) && \array_key_exists($lang, AppExtension::LOCALES)) {
            $translator->setLocale($lang);
        }
        $locale = $translator->getLocale();

        $exclude = array_values(array_slice(array_filter(
            explode(',', (string) $request->query->get('exclude', '')),
            static fn (string $id): bool => 1 === preg_match('/^[0-9a-f-]{36}$/i', $id),
        ), 0, 500));
        $limit = max(1, min(12, (int) $request->query->get('limit', 8)));
        $first = $request->query->get('first');

        $items = [];
        foreach ($this->voting->queue($me, $exclude, $limit, \is_string($first) ? $first : null) as $k) {
            $photoId = $k->getPhoto()->getId()->toRfc4122();
            $items[] = [
                'id' => $k->getId()->toRfc4122(),
                'title' => $k->getPhoto()->getTitle(),
                'author' => $k->getPhoto()->getUser()->getName(),
                'genre' => $translator->trans('genre.'.$k->getPhoto()->getGenre()),
                'votes' => $k->getVotes(),
                'votesLabel' => $translator->trans('vote.count', ['%count%' => $k->getVotes()]),
                'img' => $this->ui->mediaUrl($k->getPhoto(), 'full'),
                'photoUrl' => '/'.$locale.'/p/'.$photoId,
                'commentUrl' => '/api/photos/'.$photoId.'/comments?lang='.$locale,
                'authorUrl' => '/'.$locale.'/u/'.$k->getPhoto()->getUser()->getUsername(),
                'voteUrl' => '/api/candidates/'.$k->getId()->toRfc4122().'/vote?lang='.$locale,
            ];
        }

        return $this->json([
            'remaining' => $this->voting->remainingFor($me),
            'canVote' => $this->voting->canVote($me),
            'items' => $items,
        ]);
    }

    #[Route('/api/candidates/{id}/vote', name: 'api_candidate_vote', methods: ['POST'])]
    public function vote(string $id, Request $request, TranslatorInterface $translator): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $data = json_decode($request->getContent(), true);
        $want = \is_array($data) && (bool) ($data['vote'] ?? false);

        $lang = $request->query->get('lang');
        if (\is_string($lang) && \array_key_exists($lang, AppExtension::LOCALES)) {
            $translator->setLocale($lang);
        }

        $result = $want ? $this->voting->vote($me, $id) : $this->voting->unvote($me, $id);

        if (!isset($result['error'])) {
            return $this->json([
                'voted' => $want,
                'votes' => $result['votes'],
                'label' => $translator->trans('vote.count', ['%count%' => $result['votes']]),
            ]);
        }

        $code = substr($result['error'], \strlen('vote.error.'));
        $status = match ($code) {
            'pro_only' => 403,
            'duplicate' => 409,
            default => 422,
        };

        return $this->json([
            'error' => $translator->trans($result['error']),
            'code' => $code,
            'pricing' => 403 === $status ? '/'.$translator->getLocale().'/pricing?from=vote' : null,
            'votes' => $result['votes'] ?? 0,
        ], $status);
    }
}
