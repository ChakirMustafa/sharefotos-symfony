<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Comment;
use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Service\PhotoParts;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Commenti di una fotografia per il visore: il pannello in HTML e la scrittura
 * in JSON, cosi' si leggono e si scrivono i commenti senza uscire dal visore.
 * Rispecchia `GET` e `POST /photos/:id/comments` di src/routes/api.ts.
 */
final class PhotoCommentsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        private readonly PhotoParts $parts,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/photos/{id}/comments', name: 'api_photo_comments', methods: ['GET'])]
    public function panel(string $id, Request $request, TranslatorInterface $translator): Response
    {
        $this->useLang($request, $translator);
        $photo = $this->findPublic($id);

        $html = $this->renderView('_comments_panel.html.twig', [
            'photo_id' => $photo->getId()->toRfc4122(),
            'threads' => $this->parts->threads($photo),
        ]);

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    #[Route('/api/photos/{id}/comments', name: 'api_photo_comment_add', methods: ['POST'])]
    public function add(string $id, Request $request, TranslatorInterface $translator): JsonResponse
    {
        /** @var User $me */
        $me = $this->security->getUser();
        $this->useLang($request, $translator);
        $photo = $this->findPublic($id);

        $data = json_decode($request->getContent(), true);
        $body = trim(\is_array($data) ? (string) ($data['body'] ?? '') : '');
        if (mb_strlen($body) < 2 || mb_strlen($body) > 1000) {
            return $this->json(['error' => $translator->trans('flash.comment_length')], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $comment = (new Comment())
            ->setUser($me)
            ->setPhoto($photo)
            ->setBody($body)
            ->setLang($translator->getLocale())
            ->setParent($this->parent(\is_array($data) ? (string) ($data['parent'] ?? '') : '', $photo));

        $this->em->persist($comment);
        $this->em->flush();

        // L'economia della luce non e' ancora portata in Symfony: forma
        // invariata, guadagno a zero.
        return $this->json([
            'id' => $comment->getId()->toRfc4122(),
            'light' => ['gained' => 0, 'balance' => $me->getLight(), 'streak' => $me->getStreak()],
            'hint' => null,
            'flash' => null,
        ]);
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

    /** Il commento a cui si risponde, radice della stessa foto: le risposte stanno su un solo livello. */
    private function parent(string $id, Photo $photo): ?Comment
    {
        if ('' === $id) {
            return null;
        }
        try {
            $parent = $this->em->find(Comment::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!$parent instanceof Comment || !$parent->getPhoto()->getId()->equals($photo->getId())) {
            return null;
        }

        return $parent->getParent() ?? $parent;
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
