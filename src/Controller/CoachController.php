<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Analysis;
use App\Entity\Exercise;
use App\Entity\Photo;
use App\Entity\User;
use App\Service\Categories;
use App\Service\Coach;
use App\Service\Flash;
use App\Service\ImageStore;
use App\Service\Series;
use App\Service\Tracker;
use App\Service\Usage;
use App\Service\ViewContext;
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
 * AI Coach dell'area autenticata: memoria dei problemi ricorrenti, piano
 * settimanale, analisi di una foto, esercitazioni con relativa verifica, voto
 * di utilita' e domande di follow-up. Rispecchia src/routes/coach.ts del
 * progetto Node (la pagina di presentazione pubblica resta in index()).
 */
final class CoachController extends AbstractController
{
    /** Valutazioni d'esempio mostrate nella scheda della pagina pubblica. */
    private const GRADES = [
        'composition' => 'good',
        'light' => 'advanced',
        'impact' => 'good',
        'technique' => 'base',
    ];

    /** Titolo massimo della foto-prova ricavata dall'esercitazione. */
    private const MAX_TITLE = 100;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Coach $coach,
        private readonly Series $series,
        private readonly Usage $usage,
        private readonly ImageStore $images,
        private readonly Categories $categories,
        private readonly Tracker $tracker,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/ai-coach',
        name: 'app_ai_coach',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        return $this->render('page/ai_coach.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'grades' => self::GRADES,
        ]);
    }

    /** Panoramica del coach: memoria, piano della settimana, storico ed esercizi. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/coach',
        name: 'app_coach',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET'],
    )]
    public function coach(ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        $plan = $this->coach->currentPlan($me);
        $usage = $this->usage->thisMonth($me);

        return $this->render('page/app/coach.html.twig', [
            'grid' => 'two',
            'memory' => $this->coach->profile($me),
            'plan' => $plan,
            'extras' => null !== $plan ? $this->coach->extras($plan->getIssue(), $ctx->locale()) : null,
            'seriesLeft' => $this->series->left($me),
            'remaining' => $usage['remaining'],
            'history' => $this->em->getRepository(Analysis::class)
                ->findBy(['user' => $me], ['createdAt' => 'DESC'], 20),
            'open' => $this->em->getRepository(Exercise::class)
                ->findBy(['user' => $me, 'status' => 'OPEN'], ['createdAt' => 'DESC'], 3),
            'unanalyzed' => $this->unanalyzed($me),
            'min' => Coach::MIN_ANALYSES,
        ]);
    }

    /** Dettaglio di un'analisi, con rubrica, esercizi e chat di follow-up. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/coach/{id}',
        name: 'app_coach_analysis',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET'],
    )]
    public function analysis(string $id, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $a = $this->ownAnalysis($id, $me);
        if (null === $a) {
            throw new NotFoundHttpException();
        }

        return $this->render('page/app/coach_analysis.html.twig', [
            'grid' => 'two',
            'a' => $a,
            'exercises' => $this->em->getRepository(Exercise::class)->findBy(['analysis' => $a]),
            'chatLimit' => (int) (AppExtension::FEATURES[AppExtension::planOf($me)]['chat'] ?? 0),
        ]);
    }

    /** Registra se il feedback e' stato utile. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/coach/{id}/rate',
        name: 'app_coach_rate',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function rate(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_coach_analysis', ['id' => $id, '_locale' => $ctx->locale()]);
        $a = $this->ownAnalysis($id, $me);
        if (null === $a) {
            throw new NotFoundHttpException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $helpful = '1' === (string) $request->request->get('helpful');
        $a->setHelpful($helpful);
        $this->em->flush();
        $this->tracker->track('analysis_rated', $me, ['helpful' => $helpful]);

        return $this->redirect($back);
    }

    /** Domanda di follow-up sul contenuto dell'analisi. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/coach/{id}/ask',
        name: 'app_coach_ask',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function ask(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_coach_analysis', ['id' => $id, '_locale' => $ctx->locale()]).'#chat';
        $a = $this->ownAnalysis($id, $me);
        if (null === $a) {
            throw new NotFoundHttpException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $error = $this->coach->ask($me, $a, (string) $request->request->get('question', ''), $ctx->locale());
        if (null !== $error) {
            $this->flash->add('error', $error);
        }

        return $this->redirect($back);
    }

    /** Avvia il piano della settimana scegliendo il problema ricorrente. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/plan/start',
        name: 'app_plan_start',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function startPlan(Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_coach', ['_locale' => $ctx->locale()]).'#memory';
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $error = $this->coach->startPlan($me, $ctx->locale());
        if (null !== $error) {
            $this->flash->add('error', $error);
        }

        return $this->redirect($back);
    }

    /** Analizza una propria foto con il coach. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/photo/{id}/analyze',
        name: 'app_photo_analyze',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function analyze(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $photo = $this->ownPhoto($id, $me);
        if (null === $photo) {
            throw new NotFoundHttpException();
        }
        $photoUrl = $this->generateUrl('app_photo_edit', ['id' => $photo->getId()->toRfc4122(), '_locale' => $ctx->locale()]);
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($photoUrl);
        }

        $r = $this->coach->run($me, $photo, $ctx->locale());
        if ($r instanceof Analysis) {
            return $this->redirect($this->generateUrl('app_coach_analysis', ['id' => $r->getId()->toRfc4122(), '_locale' => $ctx->locale()]));
        }

        $this->flash->add('error', $r);

        return $this->redirect($photoUrl);
    }

    /** Segna un'esercitazione come fatta o da rifare. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/exercises/{id}/toggle',
        name: 'app_exercise_toggle',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['POST'],
    )]
    public function toggleExercise(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $back = $this->generateUrl('app_me', ['_locale' => $ctx->locale()]);
        $exercise = $this->ownExercise($id, $me);
        if (null === $exercise) {
            throw new NotFoundHttpException();
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $done = 'DONE' !== $exercise->getStatus();
        $exercise->setStatus($done ? 'DONE' : 'OPEN')->setCompletedAt($done ? new \DateTimeImmutable() : null);
        $this->em->flush();

        if ($done) {
            $this->tracker->track('exercise_completed', $me, ['skill' => $exercise->getSkill()]);
        }

        return $this->redirect($back);
    }

    /** Pagina di verifica di un'esercitazione: caricamento della foto-prova. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/exercises/{id}/verify',
        name: 'app_exercise_verify',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function verifyExercise(string $id, Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);
        $exercise = $this->ownExercise($id, $me);
        if (null === $exercise) {
            throw new NotFoundHttpException();
        }

        return $request->isMethod('POST')
            ? $this->storeProof($exercise, $me, $request, $ctx)
            : $this->verifyPage($exercise, null);
    }

    private function verifyPage(Exercise $exercise, ?string $error, int $status = 200): Response
    {
        $response = new Response();
        $response->setStatusCode($status);

        return $this->render('page/app/verify.html.twig', [
            'grid' => 'two',
            'exercise' => $exercise,
            'error' => $error,
        ], $response);
    }

    private function storeProof(Exercise $exercise, User $me, Request $request, ViewContext $ctx): Response
    {
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($this->generateUrl('app_exercise_verify', ['id' => $exercise->getId()->toRfc4122(), '_locale' => $ctx->locale()]));
        }
        if (!AppExtension::FEATURES[AppExtension::planOf($me)]['verify']) {
            return $this->verifyPage($exercise, 'pro.required', 422);
        }

        $file = $request->files->get('file');
        if (null === $file) {
            return $this->verifyPage($exercise, 'upload.error.file', 422);
        }
        if ($file->getSize() > ImageStore::MAX_BYTES) {
            return $this->verifyPage($exercise, 'upload.error.size', 422);
        }
        if (!$this->images->acceptable($file)) {
            return $this->verifyPage($exercise, 'upload.error.type', 422);
        }
        $stored = $this->images->store($file);
        if (null === $stored) {
            return $this->verifyPage($exercise, 'upload.error.read', 422);
        }

        $genre = $exercise->getAnalysis()?->getGenre() ?? $this->firstGenre($me);
        $photo = (new Photo())
            ->setUser($me)
            ->setTitle(mb_substr($exercise->getTitle(), 0, self::MAX_TITLE))
            ->setGenre($genre)
            ->setStorageKey($stored['key'])
            ->setWidth($stored['width'])
            ->setHeight($stored['height'])
            ->setExif($stored['exif'])
            ->setLang($ctx->locale());
        $this->em->persist($photo);
        foreach ($this->categories->rows($photo, [['genre' => $genre, 'section' => '']]) as $row) {
            $this->em->persist($row);
        }
        $this->em->flush();

        $error = $this->coach->verify($me, $exercise, $photo, $ctx->locale());
        if (null === $error) {
            return $this->redirect($this->generateUrl('app_exercise_verify', ['id' => $exercise->getId()->toRfc4122(), '_locale' => $ctx->locale()]));
        }

        return $this->verifyPage($exercise, $error, 422);
    }

    /**
     * Le ultime foto non ancora analizzate e non legate a una serie.
     *
     * @return list<Photo>
     */
    private function unanalyzed(User $me, int $limit = 4): array
    {
        /** @var list<Photo> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('p')->from(Photo::class, 'p')
            ->andWhere('p.user = :user')->andWhere('p.series IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM '.Analysis::class.' a WHERE a.photo = p)')
            ->setParameter('user', $me)
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return $rows;
    }

    /** Il primo genere preferito dall'utente, o "landscape" come ripiego. */
    private function firstGenre(User $me): string
    {
        $list = array_values(array_filter(array_map('trim', explode(',', $me->getGenres()))));

        return $list[0] ?? 'landscape';
    }

    private function ownAnalysis(string $id, User $me): ?Analysis
    {
        try {
            $a = $this->em->find(Analysis::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $a instanceof Analysis && $a->getUser()->getId()->equals($me->getId()) ? $a : null;
    }

    private function ownExercise(string $id, User $me): ?Exercise
    {
        try {
            $e = $this->em->find(Exercise::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $e instanceof Exercise && $e->getUser()->getId()->equals($me->getId()) ? $e : null;
    }

    private function ownPhoto(string $id, User $me): ?Photo
    {
        try {
            $p = $this->em->find(Photo::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $p instanceof Photo && $p->getUser()->getId()->equals($me->getId()) ? $p : null;
    }
}
