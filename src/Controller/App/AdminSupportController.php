<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\SupportMessage;
use App\Entity\SupportTicket;
use App\Entity\User;
use App\Service\Attachments;
use App\Service\Flash;
use App\Service\Support;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * La coda di assistenza vista dal team: elenco filtrabile, scheda completa della
 * richiesta con conversazione e note interne, risposta del team e modifica dei
 * dati del ticket. Rispecchia supportAdminRoutes di src/routes/support.ts e
 * queue()/adminTicket() di src/views/support.ts.
 */
#[IsGranted('ROLE_ADMIN')]
final class AdminSupportController extends AbstractController
{
    private const LOCALE = ['_locale' => '%app.locales_regex%'];
    private const TICKET_ID = ['id' => '[a-f0-9-]{36}'];
    private const QUEUE_STATUSES = ['OPEN', 'WAITING', 'CLOSED', 'ALL'];
    private const QUEUE_WHO = ['all', 'mine', 'none'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Support $support,
        private readonly Attachments $attachments,
    ) {
    }

    /** Coda delle richieste con ricerca, filtri per stato e assegnazione. */
    #[Route(
        '/{_locale}/app/admin/support',
        name: 'app_admin_support',
        requirements: self::LOCALE,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Request $request, ViewContext $ctx): Response
    {
        $me = $this->user($ctx);
        $status = (string) $request->query->get('status', 'OPEN');
        if (!\in_array($status, self::QUEUE_STATUSES, true)) {
            $status = 'OPEN';
        }
        $who = (string) $request->query->get('who', 'all');
        if (!\in_array($who, self::QUEUE_WHO, true)) {
            $who = 'all';
        }
        $q = mb_substr(trim((string) $request->query->get('q', '')), 0, 100);

        $qb = $this->em->createQueryBuilder()
            ->select('t')->addSelect('u', 'a')
            ->from(SupportTicket::class, 't')
            ->leftJoin('t.user', 'u')
            ->leftJoin('t.assignee', 'a');
        $this->applyQueueFilters($qb, $who, $q, $me);
        if ('ALL' !== $status) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status);
        }
        $qb->orderBy('t.lastUserAt', 'ASC')->setMaxResults(200);

        /** @var list<SupportTicket> $list */
        $list = $qb->getQuery()->getResult();

        // Conteggi per ciascuno stato, calcolati con gli stessi filtri (come nel Node)
        $counts = [];
        foreach (self::QUEUE_STATUSES as $s) {
            $cqb = $this->em->createQueryBuilder()
                ->select('COUNT(t.id)')
                ->from(SupportTicket::class, 't')
                ->leftJoin('t.user', 'u');
            $this->applyQueueFilters($cqb, $who, $q, $me);
            if ('ALL' !== $s) {
                $cqb->andWhere('t.status = :status')->setParameter('status', $s);
            }
            $counts[$s] = (int) $cqb->getQuery()->getSingleScalarResult();
        }

        // Le chiuse e la vista "tutte" partono dalla piu' recente, il resto per priorita'
        $list = 'CLOSED' === $status || 'ALL' === $status ? array_reverse($list) : Support::sortByPriority($list);

        $tabs = [];
        foreach (self::QUEUE_STATUSES as $s) {
            $tabs[$s] = $this->queueParams($s, $who, $q);
        }
        $chips = [];
        foreach (self::QUEUE_WHO as $w) {
            $chips[$w] = $this->queueParams($status, $w, $q);
        }

        return $this->render('page/app/admin/support.html.twig', [
            'grid' => 'two',
            'tickets' => $list,
            'counts' => $counts,
            'status' => $status,
            'who' => $who,
            'q' => $q,
            'tabs' => $tabs,
            'chips' => $chips,
            'message_counts' => $this->messageCounts($list),
        ]);
    }

    /** Scheda di una richiesta: conversazione completa, contesto e dati correlati. */
    #[Route(
        '/{_locale}/app/admin/support/{id}',
        name: 'app_admin_support_ticket',
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function ticket(string $id, ViewContext $ctx): Response
    {
        $ticket = $this->findTicket($id);
        $uid = $ticket->getUser()?->getId()->toRfc4122();
        $conn = $this->em->getConnection();

        $facts = [
            'photos' => $uid ? (int) $conn->fetchOne('SELECT COUNT(*) FROM "Photo" WHERE "userId" = :id', ['id' => $uid]) : 0,
            'comments' => $uid ? (int) $conn->fetchOne('SELECT COUNT(*) FROM "Comment" WHERE "userId" = :id', ['id' => $uid]) : 0,
            'reportsBy' => $uid ? (int) $conn->fetchOne('SELECT COUNT(*) FROM "Report" WHERE "userId" = :id', ['id' => $uid]) : 0,
            'reportedPhotos' => $uid ? (int) $conn->fetchOne('SELECT COUNT(*) FROM "Report" r JOIN "Photo" p ON p.id = r."photoId" WHERE p."userId" = :id', ['id' => $uid]) : 0,
            'tickets' => $this->earlierTickets($ticket),
            'match' => $uid ? null : $this->em->getRepository(User::class)->findOneBy(['email' => $ticket->getEmail()]),
        ];

        return $this->render('page/app/admin/support_ticket.html.twig', [
            'grid' => 'two',
            'ticket' => $ticket,
            'messages' => $this->support->messages($ticket, true),
            'admins' => $this->em->getRepository(User::class)->findBy(['role' => 'ADMIN'], ['name' => 'ASC']),
            'facts' => $facts,
            'me' => $this->user($ctx),
        ]);
    }

    /** Risposta del team o nota interna: l'eventuale chiusura accompagna la risposta. */
    #[Route(
        '/{_locale}/app/admin/support/{id}/post',
        name: 'app_admin_support_reply',
        methods: ['POST'],
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function reply(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $me = $this->user($ctx);
        $ticket = $this->findTicket($id);
        $back = $this->redirectToRoute('app_admin_support_ticket', ['id' => $ticket->getId()->toRfc4122(), '_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $body = trim((string) $request->request->get('body', ''));
        $file = $request->files->get('file');
        $file = $file instanceof UploadedFile ? $file : null;
        $internal = $request->request->getBoolean('internal');
        if (mb_strlen($body) < 2 || $this->attachments->tooBig($file)) {
            $flash->add('error', 'support.error.body');

            return $back;
        }

        $this->support->teamReply($ticket, $me, $body, $file, $internal);
        // Una nota non chiude: la chiusura vale solo per una risposta pubblica
        if (!$internal && $request->request->getBoolean('close')) {
            $this->support->setStatus($ticket, 'CLOSED');
        }
        $flash->add('success', $internal ? 'support.noted' : 'support.replied');

        return $back;
    }

    /** Aggiorna stato, priorita', categoria e assegnazione della richiesta. */
    #[Route(
        '/{_locale}/app/admin/support/{id}/update',
        name: 'app_admin_support_status',
        methods: ['POST'],
        requirements: self::LOCALE + self::TICKET_ID,
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function update(string $id, Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $ticket = $this->findTicket($id);
        $back = $this->redirectToRoute('app_admin_support_ticket', ['id' => $ticket->getId()->toRfc4122(), '_locale' => $ctx->locale()]);

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $back;
        }

        $status = (string) $request->request->get('status', 'OPEN');
        if (!\in_array($status, Support::STATUSES, true)) {
            $status = 'OPEN';
        }
        $priority = (string) $request->request->get('priority', 'NORMAL');
        if (!\in_array($priority, Support::PRIORITIES, true)) {
            $priority = 'NORMAL';
        }
        $category = (string) $request->request->get('category', 'other');
        if (!\in_array($category, Support::CATEGORIES, true)) {
            $category = 'other';
        }
        $assignee = $this->findAdmin((string) $request->request->get('assignee', ''));

        $ticket->setPriority($priority)->setCategory($category)->setAssignee($assignee);
        $this->support->setStatus($ticket, $status);
        $flash->add('success', 'support.saved');

        return $back;
    }

    /** Applica alla query ricerca libera e filtro di assegnazione. */
    private function applyQueueFilters(QueryBuilder $qb, string $who, string $q, User $me): void
    {
        if ('' !== $q) {
            $or = $qb->expr()->orX(
                'LOWER(t.subject) LIKE :q',
                'LOWER(t.email) LIKE :q',
                'LOWER(t.name) LIKE :q',
                'LOWER(u.username) LIKE :q',
            );
            if (1 === preg_match('/^#?(\d{1,9})$/', $q, $m)) {
                $or->add('t.number = :num');
                $qb->setParameter('num', (int) $m[1]);
            }
            $qb->andWhere($or)->setParameter('q', '%'.mb_strtolower($q).'%');
        }
        if ('mine' === $who) {
            $qb->andWhere('t.assignee = :me')->setParameter('me', $me);
        } elseif ('none' === $who) {
            $qb->andWhere('t.assignee IS NULL');
        }
    }

    /**
     * Parametri di query per un link della coda: nasconde i valori predefiniti
     * (stato aperto, tutte le assegnazioni) come fa link() nel Node.
     *
     * @return array<string, string>
     */
    private function queueParams(string $status, string $who, string $q): array
    {
        $params = [];
        if ('OPEN' !== $status) {
            $params['status'] = $status;
        }
        if ('all' !== $who) {
            $params['who'] = $who;
        }
        if ('' !== $q) {
            $params['q'] = $q;
        }

        return $params;
    }

    /**
     * Numero di messaggi per ciascuna richiesta, in una sola interrogazione.
     *
     * @param list<SupportTicket> $tickets
     *
     * @return array<string, int>
     */
    private function messageCounts(array $tickets): array
    {
        if ([] === $tickets) {
            return [];
        }

        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(m.ticket) AS tid', 'COUNT(m.id) AS n')
            ->from(SupportMessage::class, 'm')
            ->andWhere('m.ticket IN (:tickets)')
            ->setParameter('tickets', $tickets)
            ->groupBy('m.ticket')
            ->getQuery()->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['tid']] = (int) $row['n'];
        }

        return $counts;
    }

    /** Le richieste precedenti dello stesso utente o della stessa e-mail. */
    private function earlierTickets(SupportTicket $ticket): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('t')
            ->from(SupportTicket::class, 't')
            ->andWhere('t.id <> :id')
            ->setParameter('id', $ticket)
            ->setParameter('email', $ticket->getEmail())
            ->orderBy('t.createdAt', 'DESC')
            ->setMaxResults(10);

        if (null !== $ticket->getUser()) {
            $qb->andWhere('t.user = :user OR t.email = :email')->setParameter('user', $ticket->getUser());
        } else {
            $qb->andWhere('t.email = :email');
        }

        return $qb->getQuery()->getResult();
    }

    /** Una richiesta per id, altrimenti 404. */
    private function findTicket(string $id): SupportTicket
    {
        try {
            $ticket = $this->em->find(SupportTicket::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $ticket = null;
        }
        if (!$ticket instanceof SupportTicket) {
            throw new NotFoundHttpException();
        }

        return $ticket;
    }

    /** Un amministratore per id: solo gli admin possono essere assegnatari. */
    private function findAdmin(string $id): ?User
    {
        try {
            $user = '' !== $id ? $this->em->find(User::class, Uuid::fromString($id)) : null;
        } catch (\InvalidArgumentException) {
            $user = null;
        }

        return $user instanceof User && 'ADMIN' === $user->getRole() ? $user : null;
    }

    private function user(ViewContext $ctx): User
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $me;
    }
}
