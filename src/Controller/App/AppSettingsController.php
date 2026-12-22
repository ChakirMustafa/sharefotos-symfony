<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Service\Accounts;
use App\Service\Billing;
use App\Service\Flash;
use App\Service\ImageStore;
use App\Service\Tracker;
use App\Service\Usage;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Impostazioni dell'account: profilo e preferenze, avatar, esportazione dei
 * dati e cancellazione. Rispecchia le rotte /settings* di src/routes/app.ts e
 * settings()/subscription() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class AppSettingsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Usage $usage,
        private readonly Billing $billing,
        private readonly Accounts $accounts,
        private readonly ImageStore $images,
        private readonly Tracker $tracker,
        private readonly Flash $flash,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route(
        '/{_locale}/app/settings',
        name: 'app_settings',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function settings(Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);
        // Chiude un abbonamento Prime scaduto, cosi' lo stato mostrato e' quello reale
        $this->billing->settle($me);

        return $request->isMethod('POST')
            ? $this->saveProfile($request, $me, $ctx)
            : $this->show($me, $ctx);
    }

    /** Modulo delle impostazioni, con l'uso delle analisi e lo stato del piano. */
    private function show(User $me, ViewContext $ctx): Response
    {
        return $this->render('page/app/settings.html.twig', [
            'grid' => 'two',
            'usage' => $this->usage->thisMonth($me),
            'pro' => $ctx->param('pro'),
            'subscription' => $this->subscription($me),
            'notice_days' => Billing::NOTICE_DAYS,
        ]);
    }

    /** Nome, bio, livello, generi, lingua e notifiche via e-mail. */
    private function saveProfile(Request $request, User $me, ViewContext $ctx): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_settings');
        }

        $name = trim((string) $request->request->get('name', ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            $this->flash->add('error', 'register.error.name');

            return $this->redirectToRoute('app_settings');
        }

        $locale = (string) $request->request->get('locale', '');
        if (!\array_key_exists($locale, AppExtension::LOCALES)) {
            $locale = $ctx->locale();
        }

        $level = (string) $request->request->get('level', $me->getLevel());
        if (!\in_array($level, AppExtension::LEVELS, true)) {
            $level = $me->getLevel();
        }

        $genres = array_values(array_filter(
            array_map(static fn (mixed $g): string => \is_string($g) ? $g : '', $request->request->all('genres')),
            static fn (string $g): bool => \in_array($g, AppExtension::GENRES, true),
        ));

        $bio = mb_substr(trim((string) $request->request->get('bio', '')), 0, 400);

        $me->setName($name)
            ->setEmailNotify(null !== $request->request->get('emailNotify'))
            ->setBio('' !== $bio ? $bio : null)
            ->setLevel($level)
            ->setGenres(implode(',', $genres))
            ->setLocale($locale);
        $this->em->flush();

        $this->flash->add('success', 'flash.profile_saved');
        $response = new RedirectResponse($this->generateUrl('app_settings', ['_locale' => $locale]));
        $response->headers->setCookie(new Cookie(
            name: 'si_lang',
            value: $locale,
            expire: time() + 365 * 86400,
            path: '/',
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        ));

        return $response;
    }

    /** Nuovo avatar (o rimozione), poi ritorno alla pagina di provenienza. */
    #[Route(
        '/{_locale}/app/settings/avatar',
        name: 'app_settings_avatar',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function avatar(Request $request): RedirectResponse
    {
        $me = $this->currentUser();
        $back = $this->safeBack((string) $request->request->get('back', ''));

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return new RedirectResponse($back);
        }

        $key = null;
        if (null === $request->request->get('remove')) {
            $file = $request->files->get('avatar');
            $key = $file instanceof UploadedFile && $this->images->acceptable($file)
                ? $this->images->storeAvatar($file)
                : null;
            if (null === $key) {
                $this->flash->add('error', 'avatar.error');

                return new RedirectResponse($back);
            }
        }

        $old = $me->getAvatarKey();
        $me->setAvatarKey($key);
        $this->em->flush();
        if (null !== $old) {
            $this->images->remove($old);
        }
        $this->flash->add('success', null !== $key ? 'avatar.saved' : 'avatar.removed');

        return new RedirectResponse($back);
    }

    /** Esportazione GDPR in JSON, scaricata come file. */
    #[Route(
        '/{_locale}/app/settings/export',
        name: 'app_settings_export',
        methods: ['GET'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function export(): JsonResponse
    {
        $me = $this->currentUser();
        $this->tracker->track('data_export', $me);

        $response = new JsonResponse($this->accounts->exportData($me));
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="fotoshare-%s.json"', $me->getUsername()));
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        return $response;
    }

    /** Cancella l'account dopo averne confermato la password. */
    #[Route(
        '/{_locale}/app/settings/delete',
        name: 'app_settings_delete',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function delete(Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->currentUser();

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_settings');
        }

        if (!$this->hasher->isPasswordValid($me, (string) $request->request->get('password', ''))) {
            $this->flash->add('error', 'flash.wrong_password');

            return $this->redirectToRoute('app_settings');
        }

        $this->accounts->deleteUser($me);
        $this->tracker->track('account_deleted');
        $request->getSession()->invalidate();

        return $this->redirectToRoute('app_home', ['_locale' => $ctx->locale(), 'account' => 'deleted']);
    }

    /**
     * Stato dell'abbonamento per il riquadro del piano, oppure null quando il
     * piano non e' gestito da un abbonamento (sbloccato dal team).
     *
     * @return array{manual: bool, cancelled: bool, interval?: string, renewsAt?: \DateTimeImmutable, endsAt?: \DateTimeImmutable, canceledAt?: \DateTimeImmutable, lastCharge?: bool, ifCancelled?: \DateTimeImmutable, late?: bool, missed?: \DateTimeImmutable, deadline?: \DateTimeImmutable}
     */
    private function subscription(User $me): array
    {
        $s = $this->billing->state($me);
        if (null === $s) {
            return ['manual' => true, 'cancelled' => false];
        }

        $base = ['manual' => false, 'interval' => $s['interval'], 'renewsAt' => $s['renewsAt']];

        if (null !== $s['endsAt']) {
            return $base + [
                'cancelled' => true,
                'endsAt' => $s['endsAt'],
                'canceledAt' => $me->getProCanceledAt() ?? new \DateTimeImmutable(),
                'lastCharge' => $s['endsAt'] > $s['renewsAt'],
            ];
        }

        $late = $s['ifCancelled'] > $s['renewsAt'];

        return $base + [
            'cancelled' => false,
            'ifCancelled' => $s['ifCancelled'],
            'late' => $late,
            'missed' => $this->billing->deadline($s['renewsAt'])->modify('-1 second'),
            'deadline' => $this->billing->deadline($s['ifCancelled'])->modify('-1 second'),
        ];
    }

    /** Indirizzo di ritorno sicuro: solo percorsi interni, altrimenti le impostazioni. */
    private function safeBack(string $back): string
    {
        return str_starts_with($back, '/') && !str_starts_with($back, '//')
            ? $back
            : $this->generateUrl('app_settings');
    }

    private function currentUser(): User
    {
        $me = $this->getUser();
        \assert($me instanceof User);

        return $me;
    }
}
