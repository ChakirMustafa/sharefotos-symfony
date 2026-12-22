<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Report;
use App\Service\Flash;
use App\Service\ViewContext;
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
 * Moderazione delle segnalazioni: elenco dei report aperti e azione di nascondi
 * o archivia. Rispecchia le rotte /app/admin/moderation di src/routes/admin.ts e
 * la funzione moderation() di src/views/admin.ts.
 */
#[IsGranted('ROLE_ADMIN')]
final class AdminModerationController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const REPORT_ID = ['id' => '[a-f0-9-]{36}'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Elenco delle segnalazioni ancora aperte, dalla piu' recente. */
    #[Route(
        '/{_locale}/app/admin/moderation',
        name: 'app_admin_moderation',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(): Response
    {
        /** @var list<Report> $reports */
        $reports = $this->em->getRepository(Report::class)
            ->findBy(['status' => 'OPEN'], ['createdAt' => 'DESC']);

        return $this->render('page/app/admin/moderation.html.twig', ['grid' => 'two', 'reports' => $reports]);
    }

    /** Nasconde il contenuto segnalato e chiude il report, oppure lo archivia. */
    #[Route(
        '/{_locale}/app/admin/moderation/{id}',
        name: 'app_admin_moderation_update',
        methods: ['POST'],
        requirements: self::LOCALE + self::REPORT_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function update(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $back = $this->redirectToRoute('app_admin_moderation', ['_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $report = $this->findReport($id);
        $hide = 'hide' === (string) $request->request->get('action', 'dismiss');

        if ($hide) {
            if (null !== $report->getPhoto()) {
                $report->getPhoto()->setHidden(true);
            }
            if (null !== $report->getComment()) {
                $report->getComment()->setHidden(true);
            }
        }

        $report->setStatus($hide ? 'RESOLVED' : 'DISMISSED');
        $this->em->flush();

        return $back;
    }

    /** La segnalazione indicata, o 404 se l'id non e' valido o non esiste. */
    private function findReport(string $id): Report
    {
        try {
            $report = $this->em->find(Report::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $report = null;
        }

        if (!$report instanceof Report) {
            throw new NotFoundHttpException();
        }

        return $report;
    }
}
