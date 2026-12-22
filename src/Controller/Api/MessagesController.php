<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Message;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Messages;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * API JSON della messaggistica, montata su /api/messages e usata dalle finestre
 * di chat (si-chat-dock, si-inbox, si-thread). Rispecchia `messageApi` di
 * src/routes/messages.ts.
 */
final class MessagesController extends AbstractController
{
    public function __construct(
        private readonly Messages $messages,
        private readonly UserRepository $users,
        private readonly Security $security,
        private readonly AppExtension $app,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/api/messages/contacts', name: 'api_messages_contacts', methods: ['GET'])]
    public function contacts(Request $request): JsonResponse
    {
        $me = $this->me();
        $q = (string) $request->query->get('q', '');

        return $this->json(['contacts' => array_map(
            fn (User $u): array => $this->person($u),
            $this->messages->contacts($me, $q),
        )]);
    }

    #[Route('/api/messages/conversations', name: 'api_messages_conversations', methods: ['GET'])]
    public function conversations(): JsonResponse
    {
        $me = $this->me();

        $conversations = [];
        foreach ($this->messages->conversations($me) as $row) {
            $last = $row['last'];
            $conversations[] = $this->person($row['other']) + [
                'last' => [
                    'body' => null !== $last->getDeletedAt() ? $this->translator->trans('messages.deleted') : $last->getBody(),
                    'mine' => $last->getSender()->getId()->equals($me->getId()),
                    'ago' => $this->app->timeAgo($row['at']),
                ],
                'unread' => $row['unread'],
            ];
        }

        return $this->json([
            'unread' => $this->messages->unread($me),
            'conversations' => $conversations,
        ]);
    }

    #[Route('/api/messages/with/{username}', name: 'api_messages_thread', methods: ['GET'])]
    public function thread(string $username, Request $request): JsonResponse
    {
        $me = $this->me();
        $other = $this->other($username);
        $before = $request->query->get('before');

        $thread = $this->messages->thread($me, $other, \is_string($before) ? $before : null);

        return $this->json([
            'user' => $this->person($other, $this->messages->relation($me, $other)),
            'allowed' => null !== $this->messages->relation($me, $other),
            'more' => $thread['more'],
            'messages' => array_map(fn (Message $m): array => $this->message($m, $me), $thread['messages']),
        ]);
    }

    #[Route('/api/messages/with/{username}/read', name: 'api_messages_read', methods: ['POST'])]
    public function read(string $username): JsonResponse
    {
        $me = $this->me();
        // Aprire la conversazione marca i messaggi come letti.
        $this->messages->thread($me, $this->other($username));

        return $this->json(['unread' => $this->messages->unread($me)]);
    }

    #[Route('/api/messages/with/{username}', name: 'api_messages_send', methods: ['POST'])]
    public function send(string $username, Request $request): JsonResponse
    {
        $me = $this->me();
        $text = (string) $this->body($request);
        $result = $this->messages->send($me, $this->other($username), $text);
        if (\is_string($result)) {
            $status = 'messages.error.not_allowed' === $result ? 403 : 400;

            return $this->json(['error' => $this->translator->trans($result)], $status);
        }

        return $this->json(['message' => $this->message($result, $me)]);
    }

    #[Route('/api/messages/{id}/edit', name: 'api_messages_edit', methods: ['POST'])]
    public function edit(string $id, Request $request): JsonResponse
    {
        $me = $this->me();
        $result = $this->messages->change($me, $id, (string) $this->body($request));
        if (null === $result || \is_string($result)) {
            $key = \is_string($result) ? $result : 'messages.error.length';

            return $this->json(['error' => $this->translator->trans($key)], 400);
        }

        return $this->json(['message' => $this->message($result, $me)]);
    }

    #[Route('/api/messages/{id}/delete', name: 'api_messages_delete', methods: ['POST'])]
    public function delete(string $id): JsonResponse
    {
        $me = $this->me();
        $result = $this->messages->change($me, $id, null);
        if (!($result instanceof Message)) {
            return $this->json(['error' => $this->translator->trans('error.generic')], 400);
        }

        return $this->json(['message' => $this->message($result, $me)]);
    }

    private function me(): User
    {
        /** @var User $me */
        $me = $this->security->getUser();

        return $me;
    }

    private function other(string $username): User
    {
        /** @var ?User $user */
        $user = $this->users->findOneBy(['username' => $username, 'blockedAt' => null]);
        if (null === $user) {
            throw $this->createNotFoundException();
        }

        return $user;
    }

    /** Corpo JSON della richiesta come campo `body`. */
    private function body(Request $request): string
    {
        $data = json_decode($request->getContent(), true);
        $body = \is_array($data) ? ($data['body'] ?? '') : '';

        return \is_string($body) ? $body : '';
    }

    /** Messaggio nella forma attesa dal client, con l'indicazione di proprieta'. */
    private function message(Message $m, User $me): array
    {
        return $this->messages->view($m) + ['mine' => $m->getSender()->getId()->equals($me->getId())];
    }

    /** Persona per le finestre di chat, con l'avatar gia' reso in markup. */
    private function person(User $u, ?string $relation = null): array
    {
        return [
            'username' => $u->getUsername(),
            'name' => $u->getName(),
            'pro' => 'PRO' === $u->getPlan(),
            'avatar' => $this->avatar($u, 'sm'),
            'avatarLg' => $this->avatar($u, 'lg', true),
            'relation' => $relation,
        ];
    }

    /** Stesso markup della macro Twig `avatar`. */
    private function avatar(User $u, string $size, bool $ring = false): string
    {
        $n = (strlen($u->getUsername()) % 5) + 1;
        $inner = $u->getAvatarKey()
            ? sprintf('<img src="%s" alt="" loading="lazy" decoding="async">', $this->app->avatarUrl($u))
            : $this->app->initial($u);
        $cls = $ring ? ('PRO' === $u->getPlan() ? ' ring is-pro' : ' ring') : '';

        return sprintf('<span class="avatar av-%s av-c%d%s" aria-hidden="true">%s</span>', $size, $n, $cls, $inner);
    }
}
