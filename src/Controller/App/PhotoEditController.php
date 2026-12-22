<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\LicenseRequest;
use App\Entity\Photo;
use App\Entity\User;
use App\Service\Accounts;
use App\Service\Categories;
use App\Service\Flash;
use App\Service\Places;
use App\Service\Tracker;
use App\Service\ViewContext;
use App\Service\Voting;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Gestione di una fotografia caricata: titolo, categorie, descrizione,
 * visibilita', diritti e luogo in un unico modulo (lo stesso del caricamento,
 * ma con la foto gia' presente), piu' l'eliminazione. Rispecchia le rotte
 * /photo/:id/* di src/routes/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class PhotoEditController extends AbstractController
{
    private const MAX_TITLE = 100;
    private const MAX_DESCRIPTION = 2000;
    private const VISIBILITIES = ['PUBLIC', 'PRIVATE'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Categories $categories,
        private readonly Voting $voting,
        private readonly Accounts $accounts,
        private readonly Tracker $tracker,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/app/photo/{id}',
        name: 'app_photo_edit',
        methods: ['GET'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function show(string $id, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $photo = $this->owned($id, $me);

        $asks = $this->em->getRepository(LicenseRequest::class)
            ->findBy(['photo' => $photo], ['createdAt' => 'DESC']);

        return $this->render('page/app/photo.html.twig', [
            'grid' => 'two',
            'photo' => $photo,
            'categories' => $this->categories->pathsOf($photo),
            'asks' => $asks,
        ]);
    }

    /**
     * Salva in un colpo solo tutti i dati modificabili della foto, come fa il
     * modulo di caricamento.
     */
    #[Route(
        '/{_locale}/app/photo/{id}',
        name: 'app_photo_update',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function update(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->me($ctx);
        $photo = $this->owned($id, $me);

        if (!$this->validCsrf($request)) {
            return $this->back($id);
        }

        $title = trim((string) $request->request->get('title', ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > self::MAX_TITLE) {
            $this->flash->add('error', 'upload.error.title');

            return $this->back($id);
        }

        $picked = $this->categories->clean($request->request->all('categories'), $this->categoryLimit($me));
        if ([] === $picked) {
            $this->flash->add('error', 'upload.error.genre');

            return $this->back($id);
        }

        $visibility = (string) $request->request->get('visibility', $photo->getVisibility());
        if (!\in_array($visibility, self::VISIBILITIES, true)) {
            $visibility = $photo->getVisibility();
        }

        $license = (string) $request->request->get('license', $photo->getLicense());
        if (!\in_array($license, AppExtension::LICENSES, true)) {
            $license = $photo->getLicense();
        }

        $mode = Places::mode($request->request->get('geo'));
        $coords = Places::coords($request->request->get('lat'), $request->request->get('lng'))
            ?? (null !== $photo->getLat() && null !== $photo->getLng()
                ? ['lat' => $photo->getLat(), 'lng' => $photo->getLng()]
                : null);
        if ('off' !== $mode && null === $coords) {
            $this->flash->add('error', 'place.pick');

            return $this->back($id, '#place');
        }

        $description = trim((string) $request->request->get('description', ''));
        $geo = Places::data($mode, $coords, (string) $request->request->get('place', ''));

        $photo->setTitle($title)
            ->setDescription('' === $description ? null : mb_substr($description, 0, self::MAX_DESCRIPTION))
            ->setVisibility($visibility)
            ->setLicense($license)
            ->setWatermark(null !== $request->request->get('watermark'))
            ->setLat($geo['lat'])
            ->setLng($geo['lng'])
            ->setGeoExact($geo['geoExact'])
            ->setPlace($geo['place']);
        $this->em->flush();

        // Le categorie sono righe a parte; la prima resta nelle colonne storiche
        $this->categories->set($photo, $picked);

        // Una foto resa privata non puo' restare in votazione
        if ('PRIVATE' === $visibility) {
            $this->voting->withdrawPhoto($photo);
        }

        $this->tracker->track('photo_visibility', $me, ['visibility' => $visibility]);
        $this->flash->add('success', 'photo.saved');

        return $this->back($id);
    }

    #[Route(
        '/{_locale}/app/photo/{id}/delete',
        name: 'app_photo_delete',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function delete(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $photo = $this->owned($id, $this->me($ctx));

        if ($this->validCsrf($request)) {
            $this->accounts->deletePhoto($photo);
            $this->flash->add('success', 'flash.photo_deleted');
        }

        return $this->redirectToRoute('app_me');
    }

    /** Segna come gestita (o riaperta) una richiesta di licenza ricevuta. */
    #[Route(
        '/{_locale}/app/license/{id}/done',
        name: 'app_license_done',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function licenseDone(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->me($ctx);

        try {
            $ticket = $this->em->find(LicenseRequest::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $ticket = null;
        }
        if (!$ticket instanceof LicenseRequest || !$ticket->getPhoto()->getUser()->getId()->equals($me->getId())) {
            throw new NotFoundHttpException();
        }

        if ($this->validCsrf($request)) {
            $ticket->setStatus('OPEN' === $ticket->getStatus() ? 'DONE' : 'OPEN');
            $this->em->flush();
        }

        return $this->back($ticket->getPhoto()->getId()->toRfc4122(), '#rights');
    }

    /** La foto dell'utente corrente, o 404 se non gli appartiene. */
    private function owned(string $id, User $me): Photo
    {
        try {
            $photo = $this->em->getRepository(Photo::class)->findOneBy(['id' => Uuid::fromString($id), 'user' => $me]);
        } catch (\InvalidArgumentException) {
            $photo = null;
        }
        if (!$photo instanceof Photo) {
            throw new NotFoundHttpException();
        }

        return $photo;
    }

    /** Reindirizza alla pagina della foto, con un'ancora opzionale. */
    private function back(string $id, string $fragment = ''): RedirectResponse
    {
        return new RedirectResponse($this->generateUrl('app_photo_edit', ['id' => $id]).$fragment);
    }

    private function validCsrf(Request $request): bool
    {
        return $this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''));
    }

    private function me(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }

    private function categoryLimit(User $me): int
    {
        return (int) (AppExtension::FEATURES[AppExtension::planOf($me)]['categories'] ?? 1);
    }
}
