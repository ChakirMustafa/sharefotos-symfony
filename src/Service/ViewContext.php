<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Contesto di rendering condiviso da tutti i template: lingua, utente
 * autenticato, tema, token CSRF e contatori dei badge. E' l'equivalente di
 * src/views/ctx.ts del progetto Node.
 */
final class ViewContext
{
    /** Contatori calcolati una sola volta per richiesta. */
    private ?array $counts = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly Connection $connection,
        private readonly Flash $flash,
    ) {
    }

    private function request(): ?Request
    {
        return $this->requestStack->getMainRequest();
    }

    public function locale(): string
    {
        return $this->request()?->getLocale() ?? 'de';
    }

    public function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    public function authenticated(): bool
    {
        return null !== $this->user();
    }

    /** Tema scelto dall'utente, letto dal cookie `si_theme` (predefinito scuro). */
    public function theme(): string
    {
        $theme = $this->request()?->cookies->get('si_theme');

        return \in_array($theme, ['light', 'system'], true) ? $theme : 'dark';
    }

    /** Percorso corrente (con prefisso di lingua) e query string. */
    public function here(): string
    {
        return $this->path().($this->query() ? '?'.$this->query() : '');
    }

    /** Percorso corrente senza query string, prefisso di lingua incluso. */
    public function path(): string
    {
        return $this->request()?->getPathInfo() ?? '/';
    }

    /** Percorso corrente senza prefisso di lingua: "/it/explore" diventa "/explore". */
    public function unlocalized(): string
    {
        $stripped = preg_replace('#^/[a-z]{2}(?=/|$)#', '', $this->path());

        return (string) ('' === $stripped ? '/' : $stripped);
    }

    public function query(): string
    {
        return $this->request()?->getQueryString() ?? '';
    }

    /** Valore di un parametro di query string, o null quando assente. */
    public function param(string $name): ?string
    {
        $value = $this->request()?->query->get($name);

        return \is_string($value) ? $value : null;
    }

    public function route(): string
    {
        return (string) $this->request()?->attributes->get('_route', '');
    }

    /** True quando il primo segmento dell'URL e' una lingua supportata. */
    public function localized(): bool
    {
        return null !== $this->request()?->attributes->get('_locale');
    }

    /**
     * True quando il percorso corrente (senza lingua) corrisponde a una delle
     * voci di navigazione indicate: "/app" corrisponde solo esattamente, gli
     * altri prefissi corrispondono anche alle sottopagine.
     *
     * @param list<string> $prefixes
     */
    public function matchesAny(array $prefixes): bool
    {
        $here = $this->unlocalized();
        foreach ($prefixes as $prefix) {
            if ('/app' === $prefix ? '/app' === $here : str_starts_with($here, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function isCurrent(string $prefix): bool
    {
        return $this->matchesAny([$prefix]);
    }

    public function csrf(): string
    {
        return $this->csrf->getToken('api')->getValue();
    }

    /**
     * Messaggi flash della richiesta corrente (letti una sola volta).
     *
     * @return list<array{type: string, msg: string, params: array<string, string|int>}>
     */
    public function flashes(): array
    {
        return $this->flash->pull();
    }

    /**
     * Badge mostrati nella barra dell'app: notifiche non lette, richieste di
     * amicizia in attesa, messaggi non letti e striscia di giorni attivi.
     *
     * @return array{unread: int, friends: int, messages: int, streak: int}|null
     */
    public function counts(): ?array
    {
        $user = $this->user();
        if (null === $user) {
            return null;
        }
        if (null !== $this->counts) {
            return $this->counts;
        }
        $id = $user->getId()->toRfc4122();

        $unread = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM "Notification" WHERE "recipientId" = :id AND "readAt" IS NULL', ['id' => $id]);
        $friends = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM "FriendRequest" WHERE "toId" = :id AND status = :status', ['id' => $id, 'status' => 'PENDING']);
        $messages = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM "Message" m JOIN "Conversation" c ON c.id = m."conversationId"'
            .' WHERE (c."aId" = :id OR c."bId" = :id) AND m."senderId" <> :id AND m."readAt" IS NULL AND m."deletedAt" IS NULL',
            ['id' => $id],
        );

        return $this->counts = ['unread' => $unread, 'friends' => $friends, 'messages' => $messages, 'streak' => $user->getStreak()];
    }
}
