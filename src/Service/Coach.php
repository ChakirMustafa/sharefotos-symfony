<?php

declare(strict_types=1);

namespace App\Service;

use App\Catalog\Skills;
use App\Content\Academy;
use App\Entity\Analysis;
use App\Entity\CoachPlan;
use App\Entity\Critique;
use App\Entity\Exercise;
use App\Entity\Photo;
use App\Entity\Reaction;
use App\Entity\User;
use App\Repository\ChallengeRepository;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Il coach fotografico: memoria dei problemi ricorrenti, piano settimanale,
 * analisi di una foto, verifica delle esercitazioni, domande di follow-up e
 * riepilogo mensile. E' il porting di src/services/coach.ts.
 *
 * Il progetto Node ricavava le analisi dimostrative dai pixel dell'immagine
 * (imageStats) o da un'API esterna; qui l'estensione di immagine non e'
 * disponibile, quindi l'analisi dimostrativa e' deterministica a partire
 * dall'identificativo della foto e resta marcata come "simulated".
 */
final class Coach
{
    /** Analisi minime perche' il coach riconosca dei problemi ricorrenti. */
    public const MIN_ANALYSES = 3;

    /** Quante analisi recenti entrano nel profilo e quante precedenti nel riepilogo. */
    private const WINDOW = 30;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly Usage $usage,
        private readonly Academy $academy,
        private readonly ChallengeRepository $challenges,
        private readonly Tracker $tracker,
    ) {
    }

    /** Media dei quattro punteggi di un'analisi. */
    public function average(Analysis $a): int
    {
        return (int) round(($a->getComposition() + $a->getLight() + $a->getImpact() + $a->getTechnique()) / 4);
    }

    /**
     * Memoria del coach: problemi che tornano nelle foto piu' recenti e
     * progresso per competenza.
     *
     * @return array{total: int, patterns: list<array{issue: string, count: int, recent: int, recentTotal: int, improving: bool}>, skills: array<string, array{now: int, before: int}>}
     */
    public function profile(User $user): array
    {
        $list = $this->recentAnalyses($user, self::WINDOW);
        $total = \count($list);
        $recentTotal = min(5, $total);

        $counts = [];
        $recent = [];
        foreach ($list as $i => $a) {
            foreach (array_unique($a->getIssues()) as $issue) {
                $issue = (string) $issue;
                $counts[$issue] = ($counts[$issue] ?? 0) + 1;
                if ($i < $recentTotal) {
                    $recent[$issue] = ($recent[$issue] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        $patterns = [];
        foreach ($counts as $issue => $n) {
            if ($n < 2 || $n / max(1, $total) < 0.2) {
                continue;
            }
            $r = $recent[$issue] ?? 0;
            // Migliora quando compare meno nelle foto recenti che nelle precedenti.
            $improving = $total >= 6
                && $r / max(1, $recentTotal) < ($n - $r) / max(1, $total - $recentTotal) - 0.15;
            $patterns[] = ['issue' => $issue, 'count' => $n, 'recent' => $r, 'recentTotal' => $recentTotal, 'improving' => $improving];
        }

        $skills = [];
        if ($total >= 4) {
            $half = intdiv($total, 2);
            $now = \array_slice($list, 0, $half);
            $before = \array_slice($list, $half);
            foreach (Skills::SKILLS as $skill) {
                $skills[$skill] = ['now' => $this->skillAverage($now, $skill), 'before' => $this->skillAverage($before, $skill)];
            }
        }

        return ['total' => $total, 'patterns' => $patterns, 'skills' => $skills];
    }

    /** Settimana ISO nel formato "2026-W45". */
    public function week(?\DateTimeImmutable $d = null): string
    {
        $d ??= new \DateTimeImmutable();

        return $d->setTime(0, 0)->format('o-\WW');
    }

    /** Il piano della settimana corrente, con l'esercitazione collegata. */
    public function currentPlan(User $user): ?CoachPlan
    {
        return $this->em->getRepository(CoachPlan::class)
            ->findOneBy(['user' => $user, 'week' => $this->week()]);
    }

    /**
     * Crea il piano della settimana scegliendo il problema piu' frequente,
     * evitando di ripetere il focus della settimana precedente.
     */
    public function startPlan(User $user, string $locale): ?string
    {
        if (!AppExtension::FEATURES[AppExtension::planOf($user)]['memory']) {
            return $this->t('pro.required', $locale);
        }
        if (null !== $this->currentPlan($user)) {
            return null;
        }
        $p = $this->profile($user);
        if ($p['total'] < self::MIN_ANALYSES || [] === $p['patterns']) {
            return $this->t('memory.need_more', $locale, ['%n%' => self::MIN_ANALYSES]);
        }
        $last = $this->em->getRepository(CoachPlan::class)->findOneBy(['user' => $user], ['createdAt' => 'DESC']);
        $pick = (null !== $last && $last->getIssue() === $p['patterns'][0]['issue'] && isset($p['patterns'][1]))
            ? $p['patterns'][1]
            : $p['patterns'][0];
        $issue = $pick['issue'];

        $exercise = (new Exercise())
            ->setUser($user)
            ->setTitle($this->t('issue.'.$issue.'.drill_t', $locale))
            ->setInstructions($this->t('issue.'.$issue.'.drill_d', $locale))
            ->setSkill(Skills::ISSUES[$issue][0])
            ->setIssue($issue);
        $this->em->persist($exercise);

        $plan = (new CoachPlan())
            ->setUser($user)
            ->setWeek($this->week())
            ->setIssue($issue)
            ->setExercise($exercise)
            ->setNote($this->t('memory.note_default', $locale, [
                '%count%' => $pick['count'],
                '%total%' => $p['total'],
                '%issue%' => $this->t('issue.'.$issue, $locale),
            ]));
        $this->em->persist($plan);
        $this->em->flush();

        $this->tracker->track('plan_started', $user, ['issue' => $issue]);

        return null;
    }

    /**
     * Materiale extra del piano: la lezione dell'Academy collegata al problema
     * e la sfida in corso.
     *
     * @return array{lesson: ?array<string, mixed>, challenge: ?\App\Entity\Challenge}
     */
    public function extras(string $issue, string $locale): array
    {
        $slug = Skills::ISSUE_LESSON[$issue] ?? null;

        return [
            'lesson' => null !== $slug ? $this->academy->find($slug, $locale) : null,
            'challenge' => $this->challenges->active(),
        ];
    }

    /** Quante domande ha gia' ricevuto un'analisi. */
    public function questionsAsked(Analysis $a): int
    {
        return \count(array_filter($a->getChat(), static fn (array $m): bool => 'user' === ($m['role'] ?? '')));
    }

    /** Aggiunge una domanda e la risposta dimostrativa del coach. */
    public function ask(User $user, Analysis $a, string $question, string $locale): ?string
    {
        $question = trim($question);
        $limit = (int) (AppExtension::FEATURES[AppExtension::planOf($user)]['chat'] ?? 0);
        if ($limit <= 0) {
            return $this->t('pro.required', $locale);
        }
        $length = mb_strlen($question);
        if ($length < 3 || $length > 500) {
            return $this->t('chat.error_length', $locale);
        }
        if ($this->questionsAsked($a) >= $limit) {
            return $this->t('chat.limit', $locale, ['%n%' => $limit]);
        }

        $at = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $chat = $a->getChat();
        $chat[] = ['role' => 'user', 'text' => $question, 'at' => $at];
        $chat[] = ['role' => 'coach', 'text' => $this->t('chat.sim_answer', $locale), 'at' => $at];
        $a->setChat($chat);
        $this->em->flush();

        $this->tracker->track('coach_chat', $user, ['n' => $this->questionsAsked($a)]);

        return null;
    }

    /**
     * Analizza una foto e memorizza il risultato, con le esercitazioni
     * collegate. Restituisce l'analisi oppure una chiave di errore tradotta.
     */
    public function run(User $user, Photo $photo, string $locale): Analysis|string
    {
        if (!$photo->getUser()->getId()->equals($user->getId())) {
            return $this->t('error.photo_not_found', $locale);
        }
        $usage = $this->usage->thisMonth($user);
        if ($usage['remaining'] <= 0) {
            $this->tracker->track('limit_reached', $user, ['plan' => $user->getPlan()]);

            return $this->t('coach.limit_reached', $locale, ['%limit%' => $usage['limit']]);
        }

        $r = $this->simulate($photo, $user, $locale);
        $a = (new Analysis())
            ->setPhoto($photo)
            ->setUser($user)
            ->setGenre($photo->getGenre())
            ->setComposition($r['scores']['composition'])
            ->setLight($r['scores']['light'])
            ->setImpact($r['scores']['impact'])
            ->setTechnique($r['scores']['technique'])
            ->setSummary($r['summary'])
            ->setStrengths($r['strengths'])
            ->setImprovements($r['improvements'])
            ->setRubric($r['rubric'])
            ->setIssues($r['issues'])
            ->setNextStep($r['nextStep'])
            ->setCrop($r['crop'])
            ->setEdit($r['edit'])
            ->setExifNotes($r['exifNotes'])
            ->setProvider('simulated');
        $this->em->persist($a);

        foreach ($r['exercises'] as $x) {
            $exercise = (new Exercise())
                ->setUser($user)
                ->setTitle($x['title'])
                ->setInstructions($x['instructions'])
                ->setSkill($x['skill'])
                ->setIssue($x['issue'])
                ->setAnalysis($a);
            $this->em->persist($exercise);
        }
        $this->em->flush();

        $this->tracker->track('analysis_completed', $user, [
            'provider' => 'simulated',
            'costUsd' => 0,
            'first' => 0 === $usage['used'],
            'exif' => null !== $photo->getExif(),
            'crop' => null !== $r['crop'],
        ]);

        return $a;
    }

    /**
     * Verifica il foto-prova di un'esercitazione. Nel progetto Node la verifica
     * dimostrativa misurava l'immagine; qui non e' possibile, quindi il coach
     * dichiara di non poter giudicare il contenuto e l'esercitazione risulta
     * comunque applicata.
     */
    public function verify(User $user, Exercise $exercise, Photo $proof, string $locale): ?string
    {
        if (!AppExtension::FEATURES[AppExtension::planOf($user)]['verify']) {
            return $this->t('pro.required', $locale);
        }
        $verdict = [
            'applied' => true,
            'feedback' => $this->t('verify.sim_unknown', $locale),
            'provider' => 'simulated',
        ];
        $exercise->setProofPhoto($proof)->setVerdict($verdict);
        if ($verdict['applied']) {
            $exercise->setStatus('DONE')->setCompletedAt(new \DateTimeImmutable());
        }
        $this->em->flush();

        $this->tracker->track('exercise_verified', $user, [
            'applied' => $verdict['applied'],
            'issue' => $exercise->getIssue(),
            'provider' => 'simulated',
        ]);

        return null;
    }

    /**
     * Riepilogo mensile: attivita', competenza piu' migliorata, abitudine quasi
     * risolta e migliore foto pubblica del mese.
     *
     * @return array{month: string, from: \DateTimeImmutable, analyses: int, improved: ?array{skill: string, delta: int}, fixed: ?array{issue: string, before: int, now: int}, best: ?Photo, photos: int, exercises: int, reactions: int, critiques: int}
     */
    public function wrapped(User $user, string $month): array
    {
        $from = new \DateTimeImmutable($month.'-01T00:00:00');
        $to = $from->modify('+1 month');
        $inMonth = $this->analysesBetween($user, $from, $to);
        $before = $this->analysesBefore($user, $from, self::WINDOW);

        $improved = null;
        foreach (Skills::SKILLS as $skill) {
            $now = $this->skillAverage($inMonth, $skill);
            $was = $this->skillAverage($before, $skill);
            if ([] !== $inMonth && [] !== $before && (null === $improved || $now - $was > $improved['delta'])) {
                $improved = ['skill' => $skill, 'delta' => (int) round($now - $was)];
            }
        }
        if (null !== $improved && $improved['delta'] <= 0) {
            $improved = null;
        }

        $fixed = null;
        if (\count($before) >= 3 && \count($inMonth) >= 2) {
            $rb = $this->issueRates($before);
            $rm = $this->issueRates($inMonth);
            arsort($rb);
            foreach ($rb as $issue => $rate) {
                if ($rate >= 0.3 && ($rm[$issue] ?? 0) <= $rate / 2) {
                    $fixed = ['issue' => (string) $issue, 'before' => (int) round($rate * 100), 'now' => (int) round(($rm[$issue] ?? 0) * 100)];
                    break;
                }
            }
        }

        $best = null;
        foreach ($inMonth as $a) {
            $p = $a->getPhoto();
            if ('PUBLIC' === $p->getVisibility() && !$p->isHidden()
                && (null === $best || $this->average($a) > $this->average($best))) {
                $best = $a;
            }
        }

        return [
            'month' => $month,
            'from' => $from,
            'analyses' => \count($inMonth),
            'improved' => $improved,
            'fixed' => $fixed,
            'best' => $best?->getPhoto(),
            'photos' => $this->countPhotos($user, $from, $to),
            'exercises' => $this->countExercises($user, $from, $to),
            'reactions' => $this->countReactions($user, $from, $to),
            'critiques' => $this->countCritiques($user, $from, $to),
        ];
    }

    public function validMonth(string $month): bool
    {
        return 1 === preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month);
    }

    /**
     * Analisi dimostrativa deterministica: stessa foto, stesso esito. Costruita
     * dai criteri della rubrica e dai testi "coach.sim.*".
     *
     * @return array{rubric: array<string, array<string, bool>>, scores: array<string, int>, issues: list<string>, nextStep: string, summary: string, strengths: list<string>, improvements: list<string>, exercises: list<array{title: string, instructions: string, skill: string, issue: string}>, crop: ?array<string, mixed>, edit: ?array<string, mixed>, exifNotes: list<string>}
     */
    private function simulate(Photo $photo, User $user, string $locale): array
    {
        mt_srand(crc32($photo->getId()->toRfc4122().':'.$user->getId()->toRfc4122()));

        $rubric = [];
        foreach (Skills::SKILLS as $skill) {
            foreach (array_keys(Skills::RUBRIC[$skill]) as $criterion) {
                $rubric[$skill][$criterion] = mt_rand(0, 99) < 68;
            }
        }
        $scores = Skills::scoresFromRubric($rubric);

        // Problema collegato a ciascun criterio non superato.
        $issueOf = [
            'composition' => ['subject' => 'no_subject', 'placement' => 'centered', 'edges' => 'edges', 'lines' => 'horizon'],
            'light' => ['exposure' => 'highlights', 'quality' => 'flat_light', 'on_subject' => null],
            'impact' => ['story' => null, 'simplicity' => 'clutter', 'moment' => null],
            'technique' => ['focus' => 'focus', 'steady' => 'shake', 'clean' => 'noise'],
        ];
        $issues = [];
        foreach ($rubric as $skill => $checks) {
            foreach ($checks as $criterion => $ok) {
                $issue = $issueOf[$skill][$criterion] ?? null;
                if (!$ok && null !== $issue && !\in_array($issue, $issues, true)) {
                    $issues[] = $issue;
                }
            }
        }
        $issues = \array_slice($issues, 0, 4);
        if ([] === $issues) {
            $issues = ['edges'];
        }

        $balanced = $rubric['light']['exposure'];
        $exposure = $balanced ? 'balanced' : (0 === mt_rand(0, 1) ? 'dark' : 'bright');
        $contrast = $rubric['light']['quality'] ? 'contrasty' : 'flat';
        $soft = !$rubric['technique']['focus'];

        $weakest = Skills::SKILLS[0];
        foreach (Skills::SKILLS as $skill) {
            if ($scores[$skill] < $scores[$weakest]) {
                $weakest = $skill;
            }
        }
        $exKey = ['composition' => 'compo', 'light' => 'light', 'technique' => 'tech'][$weakest] ?? 'compo';
        $exSkill = ['compo' => 'composizione', 'light' => 'luce', 'tech' => 'tecnica'][$exKey];

        return [
            'rubric' => $rubric,
            'scores' => $scores,
            'issues' => $issues,
            'nextStep' => $this->t('issue.'.$issues[0].'.fix', $locale),
            'summary' => $this->t('coach.sim.summary', $locale, [
                '%genre%' => $this->t('genre.'.$photo->getGenre(), $locale),
                '%exposure%' => $this->t('coach.sim.'.$exposure, $locale),
                '%contrast%' => $this->t('coach.sim.'.$contrast, $locale),
            ]),
            'strengths' => [
                $this->t($soft ? 'coach.sim.s_soft' : 'coach.sim.s_sharp', $locale),
                $this->t($balanced ? 'coach.sim.s_exposure' : 'coach.sim.s_tonal', $locale),
            ],
            'improvements' => [
                $this->t('coach.sim.'.('dark' === $exposure ? 'i_dark' : ('bright' === $exposure ? 'i_bright' : 'i_balanced')), $locale),
                $this->t('flat' === $contrast ? 'coach.sim.i_flat' : 'coach.sim.i_contrast', $locale),
                $this->t('coach.sim.i_frame', $locale),
            ],
            'exercises' => [[
                'title' => $this->t('coach.sim.ex_'.$exKey.'_t', $locale),
                'instructions' => $this->t('coach.sim.ex_'.$exKey.'_d', $locale),
                'skill' => $exSkill,
                'issue' => $issues[0],
            ]],
            'crop' => null,
            'edit' => null,
            'exifNotes' => [],
        ];
    }

    /**
     * Le analisi piu' recenti di un utente, dalla piu' nuova.
     *
     * @return list<Analysis>
     */
    private function recentAnalyses(User $user, int $limit): array
    {
        return $this->em->getRepository(Analysis::class)
            ->findBy(['user' => $user], ['createdAt' => 'DESC'], $limit);
    }

    /**
     * @return list<Analysis>
     */
    private function analysesBetween(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<Analysis> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('a')->from(Analysis::class, 'a')
            ->andWhere('a.user = :user')->andWhere('a.createdAt >= :from')->andWhere('a.createdAt < :to')
            ->setParameter('user', $user)->setParameter('from', $from)->setParameter('to', $to)
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()->getResult();

        return $rows;
    }

    /**
     * @return list<Analysis>
     */
    private function analysesBefore(User $user, \DateTimeImmutable $from, int $limit): array
    {
        /** @var list<Analysis> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('a')->from(Analysis::class, 'a')
            ->andWhere('a.user = :user')->andWhere('a.createdAt < :from')
            ->setParameter('user', $user)->setParameter('from', $from)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return $rows;
    }

    /**
     * Media di una competenza su un gruppo di analisi.
     *
     * @param list<Analysis> $list
     */
    private function skillAverage(array $list, string $skill): int
    {
        $sum = 0;
        foreach ($list as $a) {
            $sum += match ($skill) {
                'composition' => $a->getComposition(),
                'light' => $a->getLight(),
                'impact' => $a->getImpact(),
                default => $a->getTechnique(),
            };
        }

        return (int) round($sum / max(1, \count($list)));
    }

    /**
     * Frequenza relativa di ciascun problema in un gruppo di analisi.
     *
     * @param list<Analysis> $list
     *
     * @return array<string, float>
     */
    private function issueRates(array $list): array
    {
        $counts = [];
        foreach ($list as $a) {
            foreach (array_unique($a->getIssues()) as $issue) {
                $counts[(string) $issue] = ($counts[(string) $issue] ?? 0) + 1;
            }
        }
        $total = max(1, \count($list));
        foreach ($counts as $issue => $n) {
            $counts[$issue] = $n / $total;
        }

        return $counts;
    }

    private function countPhotos(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(p.id)')->from(Photo::class, 'p')
            ->andWhere('p.user = :user')->andWhere('p.series IS NULL')
            ->andWhere('p.visibility = :pub')->andWhere('p.createdAt >= :from')->andWhere('p.createdAt < :to')
            ->setParameter('user', $user)->setParameter('pub', 'PUBLIC')
            ->setParameter('from', $from)->setParameter('to', $to)
            ->getQuery()->getSingleScalarResult();
    }

    private function countExercises(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(e.id)')->from(Exercise::class, 'e')
            ->andWhere('e.user = :user')->andWhere('e.completedAt >= :from')->andWhere('e.completedAt < :to')
            ->setParameter('user', $user)->setParameter('from', $from)->setParameter('to', $to)
            ->getQuery()->getSingleScalarResult();
    }

    private function countReactions(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.user)')->from(Reaction::class, 'r')
            ->join('r.photo', 'p')
            ->andWhere('p.user = :user')->andWhere('r.createdAt >= :from')->andWhere('r.createdAt < :to')
            ->setParameter('user', $user)->setParameter('from', $from)->setParameter('to', $to)
            ->getQuery()->getSingleScalarResult();
    }

    private function countCritiques(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')->from(Critique::class, 'c')
            ->andWhere('c.author = :user')->andWhere('c.createdAt >= :from')->andWhere('c.createdAt < :to')
            ->setParameter('user', $user)->setParameter('from', $from)->setParameter('to', $to)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<string, string|int> $params
     */
    private function t(string $key, string $locale, array $params = []): string
    {
        return $this->translator->trans($key, $params, null, $locale);
    }
}
