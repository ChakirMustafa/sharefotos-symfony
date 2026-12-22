<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Service\Accounts;
use App\Service\Flash;
use App\Service\Tracker;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Gestione degli utenti dall'area admin: elenco con ricerca e filtri, scheda di
 * modifica, blocco/sblocco ed eliminazione. Rispecchia le rotte /app/admin/users
 * di src/routes/admin.ts e le funzioni users() e userEdit() di src/views/admin.ts.
 */
#[IsGranted('ROLE_ADMIN')]
final class AdminUsersController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const USER_ID = ['id' => '[a-f0-9-]{36}'];
    private const PER_PAGE = 20;
    private const FILTERS = ['all', 'admins', 'pro', 'blocked'];


    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Tracker $tracker,
        private readonly Accounts $accounts,
    ) {
    }

    /** Elenco utenti con ricerca su nome/username/email, filtri e paginazione. */
    #[Route(
        '/{_locale}/app/admin/users',
        name: 'app_admin_users',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Request $request, ViewContext $ctx): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $filter = (string) $request->query->get('filter', 'all');
        if (!\in_array($filter, self::FILTERS, true)) {
            $filter = 'all';
        }
        $page = max(1, min(10000, (int) $request->query->get('page', '1')));

        /** @var list<User> $users */
        $users = $this->builder($filter, $q)
            ->orderBy('u.createdAt', 'DESC')
            ->setMaxResults(self::PER_PAGE)
            ->setFirstResult(($page - 1) * self::PER_PAGE)
            ->getQuery()
            ->getResult();

        $total = (int) $this->builder($filter, $q)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        // Conteggi per ciascun filtro, calcolati a prescindere dalla ricerca (come nel Node)
        $counts = [];
        foreach (self::FILTERS as $f) {
            $counts[$f] = (int) $this->builder($f, '')->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        }

        return $this->render('page/app/admin/users.html.twig', [
            'grid' => 'two',
            'users' => $users,
            'total' => $total,
            'q' => $q,
            'filter' => $filter,
            'page' => $page,
            'pages' => $pages,
            'counts' => $counts,
            'photo_counts' => $this->photoCounts($users),
        ]);
    }

    /** Scheda di un utente (GET) e salvataggio delle modifiche (POST, stessa rotta). */
    #[Route(
        '/{_locale}/app/admin/users/{id}',
        name: 'app_admin_user',
        requirements: self::LOCALE + self::USER_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function show(string $id, Request $request, ViewContext $ctx, Flash $flash): Response
    {
        $me = $this->user($ctx);
        $user = $this->findUser($id);
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
                return $this->redirectToRoute('app_admin_user', ['id' => $user->getId()->toRfc4122(), '_locale' => $ctx->locale()]);
            }

            [$data, $error] = $this->validateEdit($request, $user, $me);
            if (null === $error) {
                $this->applyEdit($user, $data);
                $this->em->flush();
                $this->tracker->track('admin_user_edit', $me, ['user' => $user->getId()->toRfc4122()]);
                $flash->add('success', 'admin.user_saved');

                return $this->redirectToRoute('app_admin_user', ['id' => $user->getId()->toRfc4122(), '_locale' => $ctx->locale()]);
            }

            return $this->render('page/app/admin/user.html.twig', [
                'grid' => 'two',
                'user' => $user,
                'form' => $data,
                'error' => $error,
                'stats' => $this->stats($user),
            ], new Response(null, 422));
        }

        return $this->render('page/app/admin/user.html.twig', [
            'grid' => 'two',
            'user' => $user,
            'form' => $this->formOf($user),
            'error' => null,
            'stats' => $this->stats($user),
        ]);
    }

    /** Blocca o sblocca un account (mai il proprio). */
    #[Route(
        '/{_locale}/app/admin/users/{id}/block',
        name: 'app_admin_user_block',
        methods: ['POST'],
        requirements: self::LOCALE + self::USER_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function block(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $me = $this->user($ctx);
        $list = $this->redirectToRoute('app_admin_users', ['_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $list;
        }

        $user = $this->findUser($id);
        if ($user->getId()->equals($me->getId())) {
            $flash->add('error', 'admin.not_self');

            return $list;
        }

        $wasBlocked = null !== $user->getBlockedAt();
        $user->setBlockedAt($wasBlocked ? null : new \DateTimeImmutable());
        $this->em->flush();
        $this->tracker->track($wasBlocked ? 'admin_user_unblock' : 'admin_user_block', $me, ['user' => $user->getId()->toRfc4122()]);
        $flash->add('success', $wasBlocked ? 'admin.unblocked' : 'admin.blocked', ['%name%' => $user->getName()]);

        // "back" e' accettato solo se e' un percorso interno
        $back = (string) $request->request->get('back', '');
        if ('' !== $back && str_starts_with($back, '/')) {
            return new RedirectResponse($back);
        }

        return $list;
    }

    /** Elimina definitivamente un account dopo la conferma del username. */
    #[Route(
        '/{_locale}/app/admin/users/{id}/delete',
        name: 'app_admin_user_delete',
        methods: ['POST'],
        requirements: self::LOCALE + self::USER_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function delete(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $me = $this->user($ctx);
        $list = $this->redirectToRoute('app_admin_users', ['_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $list;
        }

        $user = $this->findUser($id);
        if ($user->getId()->equals($me->getId())) {
            $flash->add('error', 'admin.not_self');

            return $list;
        }

        $confirm = mb_strtolower(trim((string) $request->request->get('confirm', '')));
        if ($confirm !== $user->getUsername()) {
            $flash->add('error', 'admin.confirm_wrong');

            return new RedirectResponse($this->generateUrl('app_admin_user', ['id' => $user->getId()->toRfc4122(), '_locale' => $ctx->locale()]).'#delete');
        }

        $name = $user->getName();
        $this->accounts->deleteUser($user);
        $this->tracker->track('admin_user_delete', $me);
        $flash->add('success', 'admin.deleted', ['%name%' => $name]);

        return $list;
    }

    /** QueryBuilder dell'elenco filtrato, riusato per lista, totale e conteggi. */
    private function builder(string $filter, string $q): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u');

        match ($filter) {
            'admins' => $qb->andWhere('u.role = :admin')->setParameter('admin', 'ADMIN'),
            'pro' => $qb->andWhere('u.plan = :pro')->setParameter('pro', 'PRO'),
            'blocked' => $qb->andWhere('u.blockedAt IS NOT NULL'),
            default => $qb,
        };

        if ('' !== $q) {
            $like = '%'.mb_strtolower($q).'%';
            $qb->andWhere('LOWER(u.name) LIKE :q OR u.username LIKE :q OR u.email LIKE :q')
                ->setParameter('q', $like);
        }

        return $qb;
    }

    /**
     * Valida i campi del modulo di modifica secondo le regole del Node.
     *
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function validateEdit(Request $request, User $user, User $me): array
    {
        $name = trim((string) $request->request->get('name', ''));
        $username = mb_strtolower(trim((string) $request->request->get('username', '')));
        $email = mb_strtolower(trim((string) $request->request->get('email', '')));
        $bio = trim((string) $request->request->get('bio', ''));
        $roleRaw = (string) $request->request->get('role', 'USER');
        $planRaw = (string) $request->request->get('plan', 'FREE');
        $levelRaw = (string) $request->request->get('level', '');
        $credits = max(0, min(999, (int) $request->request->get('credits', '0')));

        // Un admin non puo' togliere a se stesso il ruolo admin
        $role = ('ADMIN' === $roleRaw || $user->getId()->equals($me->getId())) ? 'ADMIN' : 'USER';
        if (!\in_array($planRaw, ['FREE', 'PLUS', 'PRO'], true)) {
            $planRaw = 'FREE';
        }

        $data = [
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'bio' => '' === $bio ? null : $bio,
            'role' => $role,
            'plan' => $planRaw,
            'level' => \in_array($levelRaw, AppExtension::LEVELS, true) ? $levelRaw : $user->getLevel(),
            'credits' => $credits,
        ];

        $error = null;
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            $error = 'register.error.name';
        } elseif (1 !== preg_match('/^[a-z0-9_.]{3,24}$/', $username)) {
            $error = 'register.error.username';
        } elseif (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $error = 'flash.email_invalid';
        }

        if (null === $error && $this->valueTaken('email', $email, $user)) {
            $error = 'register.error.email_taken';
        }
        if (null === $error && $this->valueTaken('username', $username, $user)) {
            $error = 'register.error.username_taken';
        }

        return [$data, $error];
    }

    /**
     * Applica al modello i valori validati del modulo.
     *
     * @param array<string, mixed> $data
     */
    private function applyEdit(User $user, array $data): void
    {
        $user->setName($data['name']);
        $user->setUsername($data['username']);
        $user->setEmail($data['email']);
        $user->setBio($data['bio']);
        $user->setRole($data['role']);
        $user->setPlan($data['plan']);
        $user->setLevel($data['level']);
        $user->setCritiqueCredits($data['credits']);

        if ('FREE' === $data['plan']) {
            $user->setProRenewsAt(null)->setProEndsAt(null)->setProCanceledAt(null);
        }
    }

    /**
     * Valori correnti del modulo, per il primo rendering della scheda.
     *
     * @return array<string, mixed>
     */
    private function formOf(User $user): array
    {
        return [
            'name' => $user->getName(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'bio' => $user->getBio(),
            'role' => $user->getRole(),
            'plan' => $user->getPlan(),
            'level' => $user->getLevel(),
            'credits' => $user->getCritiqueCredits(),
        ];
    }

    /** True quando un altro utente usa gia' quel valore di email o username. */
    private function valueTaken(string $field, string $value, User $user): bool
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(u.id)')->from(User::class, 'u')
            ->andWhere('u.'.$field.' = :value')->andWhere('u.id <> :id')
            ->setParameter('value', $value)->setParameter('id', $user->getId())
            ->getQuery()->getSingleScalarResult() > 0;
    }

    /** Statistiche di un utente: foto, follower, commenti e analisi. */
    private function stats(User $user): array
    {
        $id = $user->getId()->toRfc4122();
        $count = fn (string $sql): int => (int) $this->em->getConnection()->fetchOne($sql, ['id' => $id]);

        return [
            'photos' => $count('SELECT COUNT(*) FROM "Photo" WHERE "userId" = :id'),
            'followers' => $count('SELECT COUNT(*) FROM "Follow" WHERE "followedId" = :id'),
            'comments' => $count('SELECT COUNT(*) FROM "Comment" WHERE "userId" = :id'),
            'analyses' => $count('SELECT COUNT(*) FROM "Analysis" WHERE "userId" = :id'),
        ];
    }

    /**
     * Numero di foto per ciascun utente dell'elenco, in una sola query aggregata.
     *
     * @param list<User> $users
     *
     * @return array<string, int>
     */
    private function photoCounts(array $users): array
    {
        if ([] === $users) {
            return [];
        }

        $ids = array_map(static fn (User $u): string => $u->getId()->toRfc4122(), $users);
        $placeholders = implode(',', array_fill(0, \count($ids), '?'));
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT "userId" AS uid, COUNT(*) AS n FROM "Photo" WHERE "userId" IN ('.$placeholders.') GROUP BY "userId"',
            $ids,
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['uid']] = (int) $row['n'];
        }

        return $out;
    }

    /** L'utente indicato, o 404 se l'id non e' valido o non esiste. */
    private function findUser(string $id): User
    {
        try {
            $user = $this->em->find(User::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $user = null;
        }

        if (!$user instanceof User) {
            throw new NotFoundHttpException();
        }

        return $user;
    }

    private function user(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }
}
