<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Photo;
use App\Entity\User;
use App\Service\Flash;
use App\Service\Light;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use IntlDateFormatter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * "Luce": saldo, serie, missioni del giorno, post extra e vetrina. Rispecchia
 * src/routes/light.ts e page() di src/views/light.ts.
 */
#[IsGranted('ROLE_USER')]
final class AppLightController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Light $light,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/app/light',
        name: 'app_light',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $me = $this->user($ctx);
        // I saldi accumulati prima dell'esistenza dei post extra vengono convertiti qui
        if ($this->light->convert($me) > 0) {
            $this->em->refresh($me);
        }

        $active = $this->light->activeSpotlightOf($me);

        return $this->render('page/app/light.html.twig', [
            'grid' => 'two',
            'streak' => $this->light->currentStreak($me),
            'missions' => $this->light->missions($me),
            'history' => $this->light->history($me),
            'active' => $active,
            'spotlight_time' => null !== $active ? $this->time($active->getEndsAt(), $ctx->locale()) : null,
            'free' => $this->light->proSpotlightAvailable($me),
            'photos' => $this->spotlightPhotos($me),
            'extras' => $this->light->extras($me),
            'rules' => Light::RULES,
            'extra_cost' => Light::EXTRA_COST,
            'extra_days' => Light::EXTRA_DAYS,
            'streak_bonus' => Light::STREAK_BONUS,
        ]);
    }

    #[Route(
        '/{_locale}/app/light/spotlight',
        name: 'app_light_spotlight',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function spotlight(Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->user($ctx);
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $this->flash->add('error', 'error.generic');

            return $this->redirectToRoute('app_light', ['_locale' => $ctx->locale()]);
        }

        $photo = $this->ownedPhoto($me, (string) $request->request->get('photo', ''));
        $error = null !== $photo ? $this->light->spotlight($me, $photo) : 'vote.error.pick';
        if (null !== $error) {
            $this->flash->add('error', $error);
        } else {
            $this->flash->add('ok', 'light.spotlight_on');
        }

        return $this->redirectToRoute('app_light', ['_locale' => $ctx->locale()]);
    }

    /**
     * Foto pubbliche senza serie, dalla piu' recente, tra cui scegliere quella
     * da mettere in vetrina.
     *
     * @return list<Photo>
     */
    private function spotlightPhotos(User $me, int $limit = 24): array
    {
        return $this->em->createQuery(
            'SELECT p FROM App\Entity\Photo p'
            .' WHERE p.user = :me AND p.visibility = :vis AND p.hidden = false AND p.series IS NULL'
            .' ORDER BY p.createdAt DESC'
        )->setParameter('me', $me)->setParameter('vis', 'PUBLIC')->setMaxResults($limit)->getResult();
    }

    private function ownedPhoto(User $me, string $id): ?Photo
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }
        $photo = $this->em->find(Photo::class, $uuid);

        return $photo instanceof Photo && $photo->getUser()->getId()->equals($me->getId()) ? $photo : null;
    }

    /** Ora locale in formato breve, per la riga "in vetrina fino alle ...". */
    private function time(\DateTimeInterface $date, string $locale): string
    {
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::SHORT);

        return (string) $formatter->format($date);
    }

    private function user(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }
}
