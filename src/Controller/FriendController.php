<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Flash;
use App\Service\Relationship;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Azioni sulle amicizie: inviare, accettare, rifiutare, ritirare e rimuovere.
 * Ogni azione risponde con un reindirizzamento alla pagina di provenienza,
 * come i moduli del pulsante "Aggiungi amico" in src/views/friends.ts.
 */
#[IsGranted('ROLE_USER')]
final class FriendController extends AbstractController
{
    /** Schede della pagina amicizie: elenco, richieste ricevute, richieste inviate. */
    private const TABS = ['friends', 'received', 'sent'];

    #[Route(
        '/{_locale}/app/friends',
        name: 'app_friends',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Request $request, Relationship $friends, ViewContext $ctx): Response
    {
        /** @var User $me */
        $me = $ctx->user();
        $tab = (string) $request->query->get('tab', 'friends');
        if (!\in_array($tab, self::TABS, true)) {
            $tab = 'friends';
        }

        return $this->render('page/app/friends.html.twig', [
            'grid' => 'two',
            'tab' => $tab,
            'friends' => $friends->friends($me),
            'received' => $friends->requests($me, true),
            'sent' => $friends->requests($me, false),
        ]);
    }

    #[Route(
        '/{_locale}/app/friends/{username}/request',
        name: 'app_friend_request',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function request(string $username, Request $request, UserRepository $users, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        if (!$this->csrf($request)) {
            return $this->deny($request, $ctx, $flash);
        }

        $target = $this->target($username, $users);
        if (null === $target) {
            $flash->add('error', 'friends.error.invalid');

            return $this->redirect($this->back($request, $ctx));
        }

        /** @var User $me */
        $me = $ctx->user();
        $error = $friends->send($me, $target);
        if (null !== $error) {
            $flash->add('error', $error);
        } else {
            $flash->add('ok', 'friends.sent_ok', ['%name%' => $target->getName()]);
        }

        return $this->redirect($this->back($request, $ctx));
    }

    #[Route(
        '/{_locale}/app/friends/{username}/remove',
        name: 'app_friend_remove',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function remove(string $username, Request $request, UserRepository $users, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        if (!$this->csrf($request)) {
            return $this->deny($request, $ctx, $flash);
        }

        $target = $this->target($username, $users);
        if (null === $target) {
            $flash->add('error', 'friends.error.invalid');

            return $this->redirect($this->back($request, $ctx));
        }

        /** @var User $me */
        $me = $ctx->user();
        $friends->unfriend($me, $target);
        $flash->add('ok', 'friends.removed', ['%name%' => $target->getName()]);

        return $this->redirect($this->back($request, $ctx));
    }

    #[Route(
        '/{_locale}/app/friends/requests/{id}/accept',
        name: 'app_friend_accept',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function accept(string $id, Request $request, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        return $this->respond($id, true, $request, $friends, $ctx, $flash);
    }

    #[Route(
        '/{_locale}/app/friends/requests/{id}/decline',
        name: 'app_friend_decline',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function decline(string $id, Request $request, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        return $this->respond($id, false, $request, $friends, $ctx, $flash);
    }

    #[Route(
        '/{_locale}/app/friends/requests/{id}/cancel',
        name: 'app_friend_cancel',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function cancel(string $id, Request $request, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        if (!$this->csrf($request)) {
            return $this->deny($request, $ctx, $flash);
        }

        /** @var User $me */
        $me = $ctx->user();
        $friends->cancel($me, $id);
        $flash->add('ok', 'friends.cancelled');

        return $this->redirect($this->back($request, $ctx));
    }

    private function respond(string $id, bool $accept, Request $request, Relationship $friends, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        if (!$this->csrf($request)) {
            return $this->deny($request, $ctx, $flash);
        }

        /** @var User $me */
        $me = $ctx->user();
        $error = $friends->respond($me, $id, $accept);
        if (null !== $error) {
            $flash->add('error', $error);
        } else {
            $flash->add('ok', $accept ? 'friends.accepted' : 'friends.declined');
        }

        return $this->redirect($this->back($request, $ctx));
    }

    private function csrf(Request $request): bool
    {
        return $this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''));
    }

    private function deny(Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $flash->add('error', 'error.generic');

        return $this->redirect($this->back($request, $ctx));
    }

    private function target(string $username, UserRepository $users): ?User
    {
        $user = $users->findByUsername($username)[0] ?? null;

        return $user instanceof User ? $user : null;
    }

    /** Ritorna alla pagina di provenienza, senza aprire la porta a URL esterni. */
    private function back(Request $request, ViewContext $ctx): string
    {
        $back = (string) $request->request->get('back', '');

        return str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : $ctx->here();
    }
}
