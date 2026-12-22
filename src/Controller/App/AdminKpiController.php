<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Service\ViewContext;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Cruscotto degli indicatori chiave del prodotto: utenti, attivazione,
 * retention, ricavi e qualita' dell'analisi. E' il porting della rotta /kpi di
 * src/routes/admin.ts e della funzione kpi() di src/views/admin.ts, con le
 * stesse etichette e gli stessi parametri dei sottotitoli.
 */
#[IsGranted('ROLE_ADMIN')]
final class AdminKpiController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Tutti gli indicatori in un colpo solo, letti direttamente dal database. */
    #[Route(
        '/{_locale}/app/admin/kpi',
        name: 'app_admin_kpi',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $conn = $this->em->getConnection();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $week = $now->modify('-7 days')->format('Y-m-d H:i:s');
        $today = $now->format('Y-m-d');
        $yesterday = $now->modify('-1 day')->format('Y-m-d');

        $count = static fn (string $sql, array $params = []): int => (int) $conn->fetchOne($sql, $params);

        // Volumi di base
        $users = $count('SELECT COUNT(*) FROM "User"');
        $waitlist = $count('SELECT COUNT(*) FROM "WaitlistEntry"');
        $pro = $count('SELECT COUNT(*) FROM "User" WHERE plan IN (\'PLUS\', \'PRO\')');
        $analyses = $count('SELECT COUNT(*) FROM "Analysis"');
        $photos = $count('SELECT COUNT(*) FROM "Photo"');
        $exif = $count('SELECT COUNT(*) FROM "Photo" WHERE exif IS NOT NULL');
        $follows = $count('SELECT COUNT(*) FROM "Follow"');
        $critiques = $count('SELECT COUNT(*) FROM "Critique"');
        $candidates = $count('SELECT COUNT(*) FROM "Candidate"');
        $votes = $count('SELECT COUNT(*) FROM "Vote"');
        $waitingPhotos = $count('SELECT COUNT(*) FROM "Photo" WHERE visibility = \'PUBLIC\' AND "seriesId" IS NULL AND "createdAt" >= :week AND "createdAt" <= now() - interval \'1 day\'', ['week' => $week]);
        $spotlights = $count('SELECT COUNT(*) FROM "Spotlight" WHERE "startsAt" >= :week', ['week' => $week]);

        // Utenti attivi e comportamento
        $activated = $count('SELECT COUNT(DISTINCT "userId") FROM "Analysis"');
        $wau = $count('SELECT COUNT(DISTINCT "userId") FROM "Event" WHERE "userId" IS NOT NULL AND "createdAt" >= :week', ['week' => $week]);
        $voters = $count('SELECT COUNT(DISTINCT "userId") FROM "Vote"');
        $plans = $this->usersOf($conn, 'plan_started');
        $seriesUsers = $this->usersOf($conn, 'series_culled');
        $chatUsers = $this->usersOf($conn, 'coach_chat');
        $blocked = $this->usersOf($conn, 'vote_blocked');

        // Esercizi, analisi e attivita' di luce
        $exDone = $count('SELECT COUNT(*) FROM "Exercise" WHERE status = \'DONE\'');
        $rated = $count('SELECT COUNT(*) FROM "Analysis" WHERE helpful IS NOT NULL');
        $helpful = $count('SELECT COUNT(*) FROM "Analysis" WHERE helpful = true');
        $verified = $count('SELECT COUNT(*) FROM "Exercise" WHERE verdict IS NOT NULL');
        $verifiedOk = $count('SELECT COUNT(*) FROM "Exercise" WHERE verdict->>\'applied\' = \'true\'');
        $wrappedViews = $count('SELECT COUNT(*) FROM "Event" WHERE name = \'wrapped_view\'');
        $activeToday = $count('SELECT COUNT(*) FROM "User" WHERE "lastActiveDay" = :today', ['today' => $today]);
        $missionsDone = $count('SELECT COUNT(*) FROM "LightEntry" WHERE reason = \'missions\' AND day = :today', ['today' => $today]);

        // Costi e qualita'
        $cost = (float) ($conn->fetchOne('SELECT AVG("costUsd") FROM "Analysis" WHERE provider = \'anthropic\'') ?? 0);
        $avgStreak = number_format((float) ($conn->fetchOne('SELECT AVG(streak) FROM "User" WHERE "lastActiveDay" >= :yesterday', ['yesterday' => $yesterday]) ?? 0), 1, '.', '');

        // Foto pubbliche nuove che hanno ricevuto un commento altrui entro 24 ore
        $answered = $count(
            'SELECT COUNT(*) FROM "Photo" p WHERE p.visibility = \'PUBLIC\' AND p."seriesId" IS NULL'
            .' AND p."createdAt" BETWEEN :week AND now() - interval \'1 day\''
            .' AND EXISTS (SELECT 1 FROM "Comment" c WHERE c."photoId" = p.id AND c."userId" <> p."userId"'
            .' AND c."createdAt" <= p."createdAt" + interval \'1 day\')',
            ['week' => $week],
        );

        [$d7, $d7b] = $this->retention($conn, 1, 7);
        [$d30, $d30b] = $this->retention($conn, 7, 30);

        $pct = static fn (int $a, int $b): string => $b > 0 ? (int) round($a / $b * 100).'%' : '—';

        // Le tessere seguono l'ordine e le etichette del Node: [etichetta, valore, sottotitolo, parametri]
        $tiles = [
            ['kpi.users', (string) $users, 'kpi.users_sub', ['%n%' => $waitlist]],
            ['kpi.activation', $pct($activated, $users), 'kpi.activation_sub', ['%n%' => $activated]],
            ['kpi.wau', (string) $wau, 'kpi.wau_sub', []],
            ['kpi.d7', $pct($d7, $d7b), 'kpi.ratio_sub', ['%a%' => $d7, '%b%' => $d7b]],
            ['kpi.d30', $pct($d30, $d30b), 'kpi.ratio_sub', ['%a%' => $d30, '%b%' => $d30b]],
            ['kpi.exercises', (string) $exDone, 'kpi.exercises_sub', ['%n%' => $analyses]],
            ['kpi.conversion', $pct($pro, $users), 'kpi.conversion_sub', ['%n%' => $pro]],
            ['kpi.cost', '$'.number_format($cost, 4, '.', ''), 'kpi.cost_sub', []],
            ['kpi.helpful', $pct($helpful, $rated), 'kpi.helpful_sub', ['%n%' => $rated]],
            ['kpi.critiques', (string) $critiques, 'kpi.critiques_sub', ['%n%' => $follows]],
            ['kpi.plans', (string) $plans, 'kpi.plans_sub', ['%n%' => $pro]],
            ['kpi.verified', $pct($verifiedOk, $verified), 'kpi.verified_sub', ['%n%' => $verified]],
            ['kpi.series', (string) $seriesUsers, 'kpi.series_sub', []],
            ['kpi.chat', (string) $chatUsers, 'kpi.chat_sub', []],
            ['kpi.wrapped', (string) $wrappedViews, 'kpi.wrapped_sub', []],
            ['kpi.exif', $pct($exif, $photos), 'kpi.exif_sub', ['%n%' => $exif]],
            ['kpi.votes', (string) $votes, 'kpi.votes_sub', ['%c%' => $candidates, '%v%' => $voters]],
            ['kpi.vote_blocked', (string) $blocked, 'kpi.vote_blocked_sub', []],
            ['kpi.light_active', (string) $activeToday, 'kpi.light_active_sub', ['%s%' => $avgStreak, '%m%' => $missionsDone]],
            ['kpi.welcomed', $pct($answered, $waitingPhotos), 'kpi.welcomed_sub', ['%n%' => $spotlights]],
        ];

        return $this->render('page/app/admin/kpi.html.twig', ['grid' => 'two', 'tiles' => $tiles]);
    }

    /** Quanti utenti distinti hanno generato un evento con quel nome. */
    private function usersOf(Connection $conn, string $name): int
    {
        return (int) $conn->fetchOne('SELECT COUNT(DISTINCT "userId") FROM "Event" WHERE name = :name', ['name' => $name]);
    }

    /**
     * Retention a un intervallo: utenti piu' vecchi di `to` giorni che hanno
     * avuto almeno un evento tra il giorno `from` e il giorno `to` dopo la
     * registrazione. Ritorna [tenuti, base].
     *
     * @return array{0: int, 1: int}
     */
    private function retention(Connection $conn, int $from, int $to): array
    {
        $sql = sprintf(
            'SELECT COUNT(*) FILTER (WHERE EXISTS ('
            .' SELECT 1 FROM "Event" e WHERE e."userId" = u.id'
            .' AND e."createdAt" BETWEEN u."createdAt" + make_interval(days => %1$d) AND u."createdAt" + make_interval(days => %2$d)'
            .')) AS kept, COUNT(*) AS base FROM "User" u WHERE u."createdAt" <= now() - make_interval(days => %2$d)',
            $from,
            $to,
        );
        $row = $conn->fetchAssociative($sql);

        return [(int) ($row['kept'] ?? 0), (int) ($row['base'] ?? 0)];
    }
}
