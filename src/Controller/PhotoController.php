<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Service\Flash;
use App\Service\PhotoParts;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * La pagina di una fotografia: immagine, dati EXIF, diritti, luogo, reazioni,
 * commenti e foto correlate. Rispecchia `GET /p/:id` di src/routes/site.ts.
 */
final class PhotoController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        #[Autowire('%app.url%')]
        private readonly string $appUrl,
    ) {
    }

    #[Route(
        '/{_locale}/p/{id}',
        name: 'app_photo',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function show(string $id, PhotoParts $parts, ViewContext $ctx): Response
    {
        $photo = $this->find($id);
        $me = $ctx->user();

        if (!$this->photos->isPublic($photo)) {
            $owner = null !== $me && $me->getId()->equals($photo->getUser()->getId());
            if (!$owner) {
                // Gli amministratori vedono direttamente il file; per tutti gli
                // altri una foto non pubblica non esiste.
                if (null !== $me && 'ADMIN' === $me->getRole()) {
                    return $this->redirectToRoute('app_media', ['id' => $id, 'variant' => 'full']);
                }
                throw new NotFoundHttpException();
            }
        }

        $data = $parts->build($photo, $me);
        $mediaUrl = rtrim($this->appUrl, '/').'/media/'.$photo->getId().'/full';

        return $this->render('page/photo.html.twig', $data + [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'media_url_abs' => $mediaUrl,
            'json_ld' => $this->jsonLd($photo, $mediaUrl),
        ]);
    }

    /** Nuovo commento o risposta a un commento esistente. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/p/{id}/comments',
        name: 'app_photo_comment',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function comment(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $photo = $this->find($id);
        /** @var User $me */
        $me = $ctx->user();

        $back = $this->safeBack((string) $request->request->get('back', ''), $id);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $body = trim((string) $request->request->get('body', ''));
        if (mb_strlen($body) < 2) {
            $flash->add('error', 'flash.comment_length');

            return $this->redirect($back);
        }

        $comment = (new Comment())
            ->setUser($me)
            ->setPhoto($photo)
            ->setBody($body)
            ->setLang($me->getLocale())
            ->setParent($this->parent((string) $request->request->get('parent', ''), $photo));

        $this->em->persist($comment);
        $this->em->flush();

        return $this->redirect($back.'#c-'.$comment->getId()->toRfc4122());
    }

    private function find(string $id): Photo
    {
        try {
            $photo = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $photo = null;
        }
        if (!$photo instanceof Photo) {
            throw new NotFoundHttpException();
        }

        return $photo;
    }

    /** Il commento a cui si risponde, solo se appartiene alla stessa foto. */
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

        return $parent instanceof Comment && $parent->getPhoto()->getId()->equals($photo->getId()) ? $parent : null;
    }

    /** Indirizzo di ritorno sicuro: solo percorsi interni, sempre con l'ancora sostituita. */
    private function safeBack(string $back, string $id): string
    {
        $path = str_starts_with($back, '/') && !str_starts_with($back, '//')
            ? preg_replace('/#.*$/', '', $back)
            : $this->generateUrl('app_photo', ['id' => $id]);

        return (string) $path;
    }

    /** Dati strutturati della foto per i motori di ricerca. */
    private function jsonLd(Photo $photo, string $mediaUrl): string
    {
        $pageUrl = rtrim($this->appUrl, '/').'/p/'.$photo->getId();
        $user = $photo->getUser();

        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'ImageObject',
            'name' => $photo->getTitle(),
            'contentUrl' => $mediaUrl,
            'creator' => ['@type' => 'Person', 'name' => $user->getName()],
            'datePublished' => $photo->getCreatedAt()->format(\DATE_ATOM),
            'creditText' => $user->getName(),
            'copyrightNotice' => '© '.$photo->getCreatedAt()->format('Y').' '.$user->getName(),
            'license' => $photo->getLicense(),
            'acquireLicensePage' => $pageUrl.'#license',
        ];
        if (null !== $photo->getLat()) {
            $ld['contentLocation'] = [
                '@type' => 'Place',
                'name' => $photo->getPlace(),
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => $photo->getLat(),
                    'longitude' => $photo->getLng(),
                ],
            ];
        }

        return str_replace('<', '\u003c', (string) json_encode($ld, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
    }
}
