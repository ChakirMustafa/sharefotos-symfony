<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Comment;
use App\Entity\Photo;
use App\Entity\Report;
use App\Entity\User;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Segnalazione di una foto o di un commento alla moderazione.
 */
final class ReportController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/api/report', name: 'api_report', methods: ['POST'])]
    public function report(Request $request): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];

        $reason = $data['reason'] ?? null;
        if (!\is_string($reason) || !\in_array($reason, AppExtension::REPORT_REASONS, true)) {
            return $this->json(['error' => 'invalid reason'], 400);
        }

        $photoId = \is_string($data['photo'] ?? null) && '' !== $data['photo'] ? $data['photo'] : null;
        $commentId = \is_string($data['comment'] ?? null) && '' !== $data['comment'] ? $data['comment'] : null;
        if (null === $photoId && null === $commentId) {
            return $this->json(['error' => 'nothing to report'], 400);
        }

        $note = \is_string($data['note'] ?? null) && '' !== trim($data['note']) ? $data['note'] : null;

        $report = (new Report())->setUser($me)->setReason($reason)->setNote($note);
        if (null !== $photoId) {
            $report->setPhoto($this->find(Photo::class, $photoId));
        }
        if (null !== $commentId) {
            $report->setComment($this->find(Comment::class, $commentId));
        }
        $this->em->persist($report);
        $this->em->flush();

        return $this->json(['message' => $this->translator->trans('report.title')]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function find(string $class, string $id): ?object
    {
        try {
            return $this->em->find($class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
