<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Service\Payments;
use App\Service\Tracker;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pagamenti e abbonamenti visti dall'area admin: panoramica, ricavi, elenco
 * abbonati, fatture con esportazione CSV e scheda cliente. Rispecchia le rotte
 * /app/admin/payments di src/routes/admin.ts.
 */
#[IsGranted('ROLE_ADMIN')]
final class AdminPaymentsController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const PAYMENT_ID = ['id' => '[0-9a-fA-F-]{36}'];

    public function __construct(
        private readonly Payments $payments,
        private readonly Tracker $tracker,
    ) {
    }

    /** Panoramica: MRR, ricavi, abbonamenti attivi e gruppi per piano. */
    #[Route(
        '/{_locale}/app/admin/payments',
        name: 'app_admin_payments',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(): Response
    {
        return $this->render('page/app/admin/payments.html.twig', [
            'grid' => 'two',
            'overview' => $this->payments->overview(),
        ]);
    }

    /** Ricavi nel tempo e ripartizione per piano e periodo di fatturazione. */
    #[Route(
        '/{_locale}/app/admin/payments/revenue',
        name: 'app_admin_payments_revenue',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function revenue(): Response
    {
        return $this->render('page/app/admin/payments_revenue.html.twig', [
            'grid' => 'two',
            'overview' => $this->payments->overview(),
        ]);
    }

    /** Elenco abbonati con ricerca, filtri e paginazione. */
    #[Route(
        '/{_locale}/app/admin/payments/subscribers',
        name: 'app_admin_payments_subscribers',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function subscribers(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $filter = (string) $request->query->get('filter', 'all');
        if (!\in_array($filter, Payments::SUB_FILTERS, true)) {
            $filter = 'all';
        }
        $page = max(1, min(10000, (int) $request->query->get('page', '1')));

        return $this->render('page/app/admin/payments_subscribers.html.twig', [
            'grid' => 'two',
            'list' => $this->payments->subscribers($filter, $q, $page),
            'filters' => Payments::SUB_FILTERS,
            'filter' => $filter,
            'q' => $q,
            'page' => $page,
        ]);
    }

    /** Elenco fatture con ricerca, filtro periodo, filtri di stato e paginazione. */
    #[Route(
        '/{_locale}/app/admin/payments/invoices',
        name: 'app_admin_payments_invoices',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function invoices(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $filter = (string) $request->query->get('filter', 'all');
        if (!\in_array($filter, Payments::INVOICE_FILTERS, true)) {
            $filter = 'all';
        }
        $month = (string) $request->query->get('month', '');
        $page = max(1, min(10000, (int) $request->query->get('page', '1')));

        return $this->render('page/app/admin/payments_invoices.html.twig', [
            'grid' => 'two',
            'data' => $this->payments->invoices($filter, $q, $month, $page),
            'months' => $this->payments->invoiceMonths(),
            'filters' => Payments::INVOICE_FILTERS,
            'filter' => $filter,
            'q' => $q,
            'month' => $month,
            'page' => $page,
        ]);
    }

    /** Esportazione CSV delle fatture filtrate; traccia l'evento invoices_export. */
    #[Route(
        '/{_locale}/app/admin/payments/invoices.csv',
        name: 'app_admin_payments_invoices_csv',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function invoicesCsv(Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        $q = trim((string) $request->query->get('q', ''));
        $filter = (string) $request->query->get('filter', 'all');
        if (!\in_array($filter, Payments::INVOICE_FILTERS, true)) {
            $filter = 'all';
        }
        $month = (string) $request->query->get('month', '');

        $this->tracker->track('invoices_export', $me);

        $suffix = 1 === preg_match(Payments::MONTH, $month) ? '-'.$month : '';
        $response = new Response($this->payments->invoicesCsv($filter, $q, $month));
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="fotoshare-invoices%s.csv"', $suffix));

        return $response;
    }

    /** Scheda cliente: abbonamento, pagamenti e cronologia; 404 se non esiste. */
    #[Route(
        '/{_locale}/app/admin/payments/{id}',
        name: 'app_admin_payments_customer',
        requirements: self::LOCALE + self::PAYMENT_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function customer(string $id): Response
    {
        $data = $this->payments->customer($id);
        if (null === $data) {
            throw new NotFoundHttpException();
        }

        return $this->render('page/app/admin/payments_customer.html.twig', ['grid' => 'two'] + $data);
    }
}
