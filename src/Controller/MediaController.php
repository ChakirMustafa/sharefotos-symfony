<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Photo;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\ImageStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serve i media dal disco. Le immagini pubbliche possono essere conservate dai
 * browser e dalla CDN; quelle private o con filigrana restano private e sono
 * accessibili solo al proprietario, agli amministratori o a chi ha il permesso.
 *
 * E' il porting di `/media/:id/:variant?` e `/avatar/:username` di
 * src/routes/global.ts.
 */
final class MediaController extends AbstractController
{
    /** Suffissi dei file su disco, come in src/services/storage.ts. */
    private const SUFFIX = ['full' => '', 'thumb' => '_t', 'wm' => '_w'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly string $storageDir,
        private readonly UserRepository $users,
        private readonly Security $security,
    ) {
    }

    #[Route('/media/{id}/{variant}', name: 'app_media', requirements: ['variant' => 'full|thumb|wm'], defaults: ['variant' => 'full'])]
    public function media(string $id, string $variant = 'full'): BinaryFileResponse
    {
        /** @var Photo|null $photo */
        $photo = $this->em->getRepository(Photo::class)->find($id);
        if (!$photo instanceof Photo) {
            throw new NotFoundHttpException();
        }

        /** @var User|null $me */
        $me = $this->security->getUser();
        $owner = null !== $me && $me->getId()->equals($photo->getUser()->getId());
        $admin = null !== $me && 'ADMIN' === $me->getRole();
        $public = 'PUBLIC' === $photo->getVisibility() && !$photo->isHidden() && null === $photo->getUser()->getBlockedAt();

        if (!$public && !$owner && !$admin) {
            throw new NotFoundHttpException();
        }

        // La filigrana si applica solo alle immagini non proprie e non alle miniature
        $marked = $photo->isWatermark() && 'thumb' !== $variant && !$owner && !$admin;
        $file = $this->resolve($photo->getStorageKey(), $marked ? 'wm' : $variant);

        // La versione con filigrana e le miniature possono non essere state
        // generate: in quel caso si ripiega sull'immagine originale.
        if (null === $file && $marked) {
            $file = $this->resolve($photo->getStorageKey(), 'full');
        }
        if (null === $file && 'thumb' === $variant) {
            $file = $this->resolve($photo->getStorageKey(), 'full');
        }
        if (null === $file) {
            throw new NotFoundHttpException();
        }

        // Solo le immagini identiche per tutti possono essere conservate a lungo
        $cache = (!$public || $photo->isWatermark()) ? 'private, max-age=600' : 'public, max-age=86400';

        return $this->serve($file, $cache);
    }

    #[Route('/avatar/{username}', name: 'app_avatar')]
    public function avatar(string $username): BinaryFileResponse
    {
        $user = $this->users->findByUsername($username)[0] ?? null;
        if (!$user instanceof User || null === $user->getAvatarKey()) {
            throw new NotFoundHttpException();
        }
        $file = $this->resolve($user->getAvatarKey(), 'full');
        if (null === $file) {
            throw new NotFoundHttpException();
        }

        return $this->serve($file, 'public, max-age=86400');
    }

    /** Percorso assoluto del file sul disco, oppure null se non esiste. */
    private function resolve(string $key, string $variant): ?string
    {
        // La chiave e' un UUID: si rifiuta qualsiasi cosa possa uscire dalla cartella
        if (1 !== preg_match('/^[a-zA-Z0-9-]+$/', $key)) {
            return null;
        }
        $base = sprintf('%s/%s%s', rtrim($this->storageDir, '/'), $key, self::SUFFIX[$variant] ?? '');
        foreach (ImageStore::EXTENSIONS as $ext) {
            if (is_file($base.'.'.$ext)) {
                return $base.'.'.$ext;
            }
        }

        return null;
    }

    /** Serve il file dichiarando il tipo di contenuto reale. */
    private function serve(string $path, string $cacheControl): BinaryFileResponse
    {
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', match (strtolower(pathinfo($path, \PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'image/webp',
        });
        $response->headers->set('Cache-Control', $cacheControl);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE);

        return $response;
    }
}
