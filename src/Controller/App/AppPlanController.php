<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Service\Billing;
use App\Service\Flash;
use App\Service\Tracker;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use IntlDateFormatter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Abbonamento: attivazione, disdetta, ripensamento e gestione fatturazione.
 * Rispecchia le rotte POST /plan/* di src/routes/app.ts. Senza Stripe
 * configurato l'attivazione funziona in modalita' demo.
 */
#[IsGranted('ROLE_USER')]
final class AppPlanController extends AbstractController
{
    /** Piani attivabili online; Free si riottiene lasciando scadere l'abbonamento. */
    private const PAID = ['PLUS', 'PRO'];

    public function __construct(
        private readonly Billing $billing,
        private readonly Tracker $tracker,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/app/plan/subscribe',
        name: 'app_plan_subscribe',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function subscribe(Request $request): RedirectResponse
    {
        $me = $this->user();
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_settings');
        }

        $plan = (string) $request->request->get('plan', 'PRO');
        if (!\in_array($plan, self::PAID, true)) {
            $plan = 'PRO';
        }
        $interval = (string) $request->request->get('interval', 'month');
        if (!\in_array($interval, AppExtension::INTERVALS, true)) {
            $interval = 'month';
        }

        if ('PRO' === $me->getPlan() || $me->getPlan() === $plan) {
            return $this->redirectToRoute('app_settings');
        }
        // Da Plus a Prime il passaggio e' immediato, senza nuovo pagamento
        if ('PLUS' === $me->getPlan()) {
            $this->billing->upgrade($me);

            return $this->redirectToRoute('app_settings', ['pro' => 'ok']);
        }

        $this->tracker->track('checkout_started', $me, ['plan' => $plan, 'interval' => $interval]);
        $this->billing->startDemo($me, $plan, $interval);
        $this->tracker->track('PRO' === $plan ? 'upgrade_pro' : 'upgrade_plus', $me, ['demo' => true, 'interval' => $interval]);

        return $this->redirectToRoute('app_settings', ['pro' => 'demo']);
    }

    /** Disdetta: l'abbonamento resta attivo fino alla fine del periodo. */
    #[Route(
        '/{_locale}/app/plan/cancel',
        name: 'app_plan_cancel',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function cancel(Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $this->user();
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_settings');
        }

        $end = $this->billing->cancel($me);
        if (null !== $end) {
            $this->flash->add('success', 'flash.pro_cancelled', ['%date%' => $this->day($end, $ctx->locale())]);
        }

        return $this->redirectToRoute('app_settings');
    }

    /** Portale di fatturazione Stripe; senza Stripe non c'e' nulla da gestire. */
    #[Route(
        '/{_locale}/app/plan/billing',
        name: 'app_plan_billing',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function billing(): RedirectResponse
    {
        return $this->redirectToRoute('app_settings');
    }

    /** Ripensamento: annulla la disdetta finche' Prime non e' terminato. */
    #[Route(
        '/{_locale}/app/plan/resume',
        name: 'app_plan_resume',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function resume(Request $request): RedirectResponse
    {
        $me = $this->user();
        if ($this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            $this->billing->resume($me);
            $this->flash->add('success', 'flash.pro_resumed');
        }

        return $this->redirectToRoute('app_settings');
    }

    /** Data per esteso nella lingua corrente. */
    private function day(\DateTimeInterface $date, string $locale): string
    {
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::LONG, IntlDateFormatter::NONE, null, null, 'd MMMM y');

        return (string) $formatter->format($date);
    }

    private function user(): User
    {
        $me = $this->getUser();
        \assert($me instanceof User);

        return $me;
    }
}
