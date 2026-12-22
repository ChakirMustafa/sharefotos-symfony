<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Photo;
use App\Repository\PhotoRepository;
use App\Service\PhotoParts;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Il dettaglio di una fotografia per il visore: descrizione, reazioni, foto
 * correlate, dati di scatto e commenti, in HTML nella lingua della pagina.
 * E' quello che il visore mostra sotto la foto. Rispecchia
 * `GET /photos/:id/details` di src/routes/api.ts.
 */
final class PhotoDetailsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        private readonly PhotoParts $parts,
    ) {
    }

    #[Route('/api/photos/{id}/details', name: 'api_photo_details', methods: ['GET'])]
    public function details(string $id, Request $request, TranslatorInterface $translator, ViewContext $ctx): Response
    {
        $this->useLang($request, $translator);
        $photo = $this->findPublic($id);

        $html = $this->renderView('_photo_details.html.twig', $this->parts->build($photo, $ctx->user()));

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** La fotografia, ma solo se pubblica: le altre non esistono per il visore. */
    private function findPublic(string $id): Photo
    {
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $photo = null;
        }
        if (!$photo instanceof Photo || !$this->photos->isPublic($photo)) {
            throw new NotFoundHttpException();
        }

        return $photo;
    }

    /** Lingua dell'interfaccia richiesta con `?lang=`, usata solo se supportata. */
    private function useLang(Request $request, TranslatorInterface $translator): void
    {
        $lang = $request->query->get('lang');
        if (\is_string($lang) && \array_key_exists($lang, AppExtension::LOCALES)) {
            $request->setLocale($lang);
            $translator->setLocale($lang);
        }
    }
}
