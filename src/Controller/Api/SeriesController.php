<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Series as SeriesEntity;
use App\Entity\User;
use App\Service\ImageStore;
use App\Service\Series;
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
 * Caricamento di uno scatto di una serie: il browser ridimensiona la foto e la
 * invia da sola, cosi' il server non tocca i pixel. Rispecchia
 * POST /api/series/:id/photos di src/routes/api.ts.
 */
final class SeriesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Series $series,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/api/series/{id}/photos', name: 'api_series_photos', methods: ['POST'])]
    public function upload(string $id, Request $request): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();
        $locale = $this->locale($request);

        $s = $this->ownSeries($id, $me);
        if (null === $s) {
            return $this->json(['error' => 'not found'], 404);
        }

        $file = $request->files->get('file');
        if (null === $file || $file->getSize() > ImageStore::MAX_BYTES) {
            return $this->json(['error' => $this->translator->trans('upload.error.file', [], null, $locale)], 422);
        }

        $result = $this->series->add($s, $file, $locale);
        if (\is_string($result)) {
            return $this->json(['error' => $result], 422);
        }

        return $this->json(['id' => $result->getId()->toRfc4122()]);
    }

    /** Lingua dell'interfaccia richiesta dal componente nell'URL (?lang=xx). */
    private function locale(Request $request): string
    {
        $lang = $request->query->get('lang');

        return \is_string($lang) && \array_key_exists($lang, AppExtension::LOCALES) ? $lang : $request->getLocale();
    }

    private function ownSeries(string $id, User $me): ?SeriesEntity
    {
        try {
            $s = $this->em->find(SeriesEntity::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $s instanceof SeriesEntity && $s->getUser()->getId()->equals($me->getId()) ? $s : null;
    }
}
