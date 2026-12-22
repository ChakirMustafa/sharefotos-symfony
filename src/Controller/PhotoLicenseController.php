<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Service\Flash;
use App\Service\Rights;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Richiesta di licenza su una fotografia pubblica. Serve l'accesso: solo un
 * utente autenticato puo' scrivere all'autore. Rispecchia
 * `POST /p/:id/license` di src/routes/site.ts.
 */
final class PhotoLicenseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        private readonly Rights $rights,
    ) {
    }

    #[Route(
        '/{_locale}/p/{id}/license',
        name: 'app_photo_license',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function request(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $locale = $ctx->locale();
        $back = $this->generateUrl('app_photo', ['id' => $id, '_locale' => $locale]);
        /** @var User|null $me */
        $me = $ctx->user();

        if (null === $me) {
            return $this->redirect($this->generateUrl('app_login', ['next' => $back]));
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $photo = $this->findPublic($id);
        $error = $this->rights->request(
            $me,
            $photo,
            (string) $request->request->get('usage', ''),
            (string) $request->request->get('message', ''),
        );

        $flash->add(null === $error ? 'success' : 'error', $error ?? 'license.sent');

        return $this->redirect($back.'#license');
    }

    /** La fotografia, ma solo se e' visibile a tutti. */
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
}
