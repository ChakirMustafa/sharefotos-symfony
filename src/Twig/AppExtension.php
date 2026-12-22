<?php

declare(strict_types=1);

namespace App\Twig;

use App\Catalog\Sections;
use App\Catalog\Skills;
use App\Entity\Challenge;
use App\Entity\Photo;
use App\Entity\User;
use IntlDateFormatter;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFunction;

/**
 * Espone al template il design system dell'applicazione: icone SVG, avatar,
 * URL dei media, cataloghi di dominio (generi, reazioni, piani) e helper di
 * formattazione. E' l'equivalente Twig di src/views/ui.ts e src/lib/*.ts.
 */
final class AppExtension extends AbstractExtension implements GlobalsInterface
{
    /** Path SVG (viewBox 0 0 24 24) delle icone dell'interfaccia. */
    public const ICONS = [
        'home' => 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
        'explore' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM15.5 8.5l-2 5-5 2 2-5z',
        'plus' => 'M12 5v14M5 12h14',
        'search' => 'M11 4a7 7 0 1 1 0 14 7 7 0 0 1 0-14zM20.5 20.5 16 16',
        'life' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM5.6 5.6l3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6',
        'help' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.6 9.2a2.5 2.5 0 1 1 3.4 2.3c-.6.3-1 .8-1 1.5v.5M12 17h.01',
        'critique' => 'M12 20h9M16.5 3.5a2.1 2.1 0 1 1 3 3L7 19l-4 1 1-4z',
        'coach' => 'M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z',
        'stack' => 'M4 8h12v12H4zM8 4h12v12',
        'star' => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z',
        'challenge' => 'M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0zM17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3',
        'me' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'pin' => 'M12 21s-7-6.1-7-11.5a7 7 0 0 1 14 0C19 14.9 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'friends' => 'M8 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM16 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2 20a6 6 0 0 1 12 0M12.5 15.5A6 6 0 0 1 22 20',
        'folio' => 'M3 5h8v6H3zM13 5h8v14h-8zM3 13h8v6H3z',
        'bookmark' => 'M6 3h12v18l-6-4-6 4z',
        'spark' => 'M12 3v4M12 17v4M3 12h4M17 12h4M6.3 6.3l2.8 2.8M14.9 14.9l2.8 2.8M6.3 17.7l2.8-2.8M14.9 9.1l2.8-2.8',
        'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z',
        'gear' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 2.9-1.2V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.1a2 2 0 0 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
        'users' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 7M18 14a6 6 0 0 1 4 7',
        'flag' => 'M5 21V4M5 4h11l-2 4 2 4H5',
        'chart' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'card' => 'M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 10h18M7 15h3',
        'chat' => 'M21.5 2.5 10.5 13.5M21.5 2.5l-7 19-4-8-8-4 19-7z',
        'bell' => 'M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
    ];

    public const GENRES = [
        'landscape', 'nature', 'animals', 'people', 'nude', 'street', 'reportage',
        'architecture', 'technique', 'still-life', 'sport', 'events', 'travel',
        'night', 'black-and-white', 'creative', 'ki',
    ];

    public const REACTIONS = ['love' => '❤️', 'fire' => '🔥', 'light' => '✨', 'compo' => '📐', 'wow' => '🤯'];

    public const LEVELS = ['principiante', 'amatoriale', 'avanzato'];

    public const LICENSES = ['ARR', 'CC_BY', 'CC_BY_SA', 'CC_BY_NC', 'CC_BY_NC_ND', 'CC0'];

    public const LICENSE_USES = ['editorial', 'commercial', 'personal', 'other'];

    /** Deed Creative Commons di ciascuna licenza; ARR (tutti i diritti riservati) non ne ha una. */
    public const LICENSE_DEEDS = [
        'ARR' => null,
        'CC_BY' => 'https://creativecommons.org/licenses/by/4.0/',
        'CC_BY_SA' => 'https://creativecommons.org/licenses/by-sa/4.0/',
        'CC_BY_NC' => 'https://creativecommons.org/licenses/by-nc/4.0/',
        'CC_BY_NC_ND' => 'https://creativecommons.org/licenses/by-nc-nd/4.0/',
        'CC0' => 'https://creativecommons.org/publicdomain/zero/1.0/',
    ];

    public const REPORT_REASONS = ['rights', 'inappropriate', 'spam', 'harassment', 'ai_generated'];

    public const LAYOUTS = ['grid', 'columns', 'single'];

    /** Nomi dei piani mostrati all'utente, dal piu' economico al piu' completo. */
    public const PLANS = ['FREE' => 'Free', 'PLUS' => 'Plus', 'PRO' => 'Prime'];

    /** Caratteristiche abilitate da ciascun piano. */
    public const FEATURES = [
        'FREE' => ['memory' => false, 'verify' => false, 'vote' => false, 'propose' => false, 'translate' => false, 'portfolio' => false, 'uploads_week' => 1, 'chat' => 0, 'series_month' => 0, 'series_photos' => 0, 'portfolio_photos' => 0, 'categories' => 1],
        'PLUS' => ['memory' => false, 'verify' => false, 'vote' => true, 'propose' => true, 'translate' => true, 'portfolio' => true, 'uploads_week' => 10, 'chat' => 3, 'series_month' => 3, 'series_photos' => 30, 'portfolio_photos' => 30, 'categories' => 3],
        'PRO' => ['memory' => true, 'verify' => true, 'vote' => true, 'propose' => true, 'translate' => true, 'portfolio' => true, 'uploads_week' => 20, 'chat' => 10, 'series_month' => 10, 'series_photos' => 50, 'portfolio_photos' => 60, 'categories' => 6],
    ];

    /** Periodi di fatturazione: numero di mesi coperti e sconto applicato. */
    public const INTERVALS = ['month', 'quarter', 'year'];

    public const MONTHS = ['month' => 1, 'quarter' => 3, 'year' => 12];

    /** Prezzo in euro di ciascun piano per periodo di fatturazione. */
    public const PRICES = [
        'PLUS' => ['month' => 5.0, 'quarter' => 13.5, 'year' => 48.0],
        'PRO' => ['month' => 7.0, 'quarter' => 18.9, 'year' => 67.2],
    ];

    /** Analisi AI incluse in ciascun piano ogni mese. */
    public const ANALYSES_LIMITS = ['FREE' => 5, 'PLUS' => 20, 'PRO' => 60];

    public const LOCALES = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'es' => 'Español', 'it' => 'Italiano', 'nl' => 'Nederlands', 'pl' => 'Polski', 'pt' => 'Português', 'ar' => 'العربية'];

    public const RTL = ['ar'];

    /**
     * Voci tradotte usate dai componenti di chat (si-chat-dock, si-inbox,
     * si-thread): vengono serializzate in JSON nell'attributo `i18n`.
     */
    private const CHAT_KEYS = [
        'edit', 'delete', 'delete_confirm', 'deleted', 'edited', 'save', 'cancel',
        'options', 'new', 'to', 'search', 'none', 'placeholder', 'send',
        'rel.friends', 'rel.mutual', 'rel.following', 'rel.follower',
        'not_allowed', 'older', 'error', 'you', 'close', 'empty_thread',
        'today', 'yesterday', 'title', 'inbox_empty',
    ];

    public const OG_LOCALES = ['de' => 'de_DE', 'en' => 'en_GB', 'fr' => 'fr_FR', 'es' => 'es_ES', 'it' => 'it_IT', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'pt' => 'pt_PT', 'ar' => 'ar_AR'];

    /** Cache delle rotte che richiedono il segnaposto {_locale}. */
    private ?array $localizedRoutes = null;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly RouterInterface $router,
        private readonly string $cdnUrl = '',
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('icon_path', fn (string $name): string => self::ICONS[$name] ?? ''),
            new TwigFunction('u', $this->url(...)),
            new TwigFunction('avatar_url', $this->avatarUrl(...)),
            new TwigFunction('media_url', $this->mediaUrl(...)),
            new TwigFunction('initial', $this->initial(...)),
            new TwigFunction('plan_label', fn (User|string|null $u): string => self::PLANS[self::planOf($u)]),
            new TwigFunction('is_pro', fn (?User $u): bool => $u?->getPlan() === 'PRO'),
            new TwigFunction('is_paid', fn (?User $u): bool => \in_array($u?->getPlan(), ['PLUS', 'PRO'], true)),
            new TwigFunction('is_admin', fn (?User $u): bool => $u?->getRole() === 'ADMIN'),
            new TwigFunction('reaction_emoji', fn (?string $kind): string => self::REACTIONS[$kind] ?? ''),
            new TwigFunction('time_ago', $this->timeAgo(...)),
            new TwigFunction('date_long', $this->dateLong(...)),
            new TwigFunction('first_plan_with', fn (string $feature): string => $this->firstPlanWith($feature)),
            new TwigFunction('plan_feature', fn (User|string|null $u, string $feature) => self::FEATURES[self::planOf($u)][$feature] ?? null),
            new TwigFunction('section_trail', Sections::trail(...)),
            new TwigFunction('grade', static fn (int $score): string => Skills::grade($score)),
            new TwigFunction('challenge_text', $this->challengeText(...)),
            new TwigFunction('genre_list', static fn (?User $u): array => $u ? array_values(array_filter(array_map('trim', explode(',', $u->getGenres())))) : []),
            new TwigFunction('analyses_limit', fn (User|string|null $u): int => self::ANALYSES_LIMITS[self::planOf($u)]),
            new TwigFunction('challenge_status', fn (?Challenge $ch): string => $this->challengeStatus($ch)),
            new TwigFunction('month_long', $this->monthLong(...)),
            new TwigFunction('chat_i18n', $this->chatI18n(...)),
            new TwigFunction('absolute_media_url', $this->absoluteMediaUrl(...)),
            new TwigFunction('exif_line', $this->exifLine(...)),
            new TwigFunction('plan_price', static fn (string $plan, string $interval): float => self::PRICES[$plan][$interval] ?? 0.0),
            new TwigFunction('plan_price_month', static fn (string $plan, string $interval): float => (self::PRICES[$plan][$interval] ?? 0.0) / self::MONTHS[$interval]),
            new TwigFunction('plan_saving', static fn (string $plan, string $interval): int => (int) round((1 - ((self::PRICES[$plan][$interval] ?? 0.0) / self::MONTHS[$interval]) / (self::PRICES[$plan]['month'] ?? 1.0)) * 100)),
            new TwigFunction('plan_max_saving', static function (string $interval): int {
                $max = 0;
                foreach (['PLUS', 'PRO'] as $plan) {
                    $max = max($max, (int) round((1 - ((self::PRICES[$plan][$interval] ?? 0.0) / self::MONTHS[$interval]) / (self::PRICES[$plan]['month'] ?? 1.0)) * 100));
                }

                return $max;
            }),
        ];
    }

    public function getGlobals(): array
    {
        return [
            'icons' => self::ICONS,
            'genres' => self::GENRES,
            'sections' => Sections::TREE,
            'skills' => Skills::SKILLS,
            'skill_colors' => Skills::COLORS,
            'reactions' => self::REACTIONS,
            'levels' => self::LEVELS,
            'licenses' => self::LICENSES,
            'license_uses' => self::LICENSE_USES,
            'license_deeds' => self::LICENSE_DEEDS,
            'report_reasons' => self::REPORT_REASONS,
            'layouts' => self::LAYOUTS,
            'plan_names' => self::PLANS,
            'locales' => self::LOCALES,
            'rtl_locales' => self::RTL,
            'og_locales' => self::OG_LOCALES,
            'plan_intervals' => self::INTERVALS,
            'plan_months' => self::MONTHS,
            'plan_prices' => self::PRICES,
            'favicon' => 'data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 32 32\'%3E%3Crect width=\'32\' height=\'32\' rx=\'7\' fill=\'%23c8ff3d\'/%3E%3Cpath d=\'M7 12V7h5M20 7h5v5M25 20v5h-5M12 25H7v-5\' fill=\'none\' stroke=\'%230b0d10\' stroke-width=\'3.4\' stroke-linecap=\'round\' stroke-linejoin=\'round\'/%3E%3Ccircle cx=\'19\' cy=\'13\' r=\'3.4\' fill=\'%230b0d10\'/%3E%3C/svg%3E',
            'cdn_url' => $this->cdnUrl,
        ];
    }

    /**
     * URL interno: alle rotte localizzate viene aggiunta automaticamente la
     * lingua corrente, cosi' `u('app_explore')` diventa "/it/explore" mentre
     * `u('api_search')` resta "/api/search".
     *
     * @param array<string, mixed> $params
     */
    public function url(string $route, array $params = []): string
    {
        if ($this->isLocalized($route) && !isset($params['_locale'])) {
            $params['_locale'] = $this->translator->getLocale();
        }

        return $this->router->generate($route, $params);
    }

    /** True quando la rotta contiene il segnaposto {_locale} nel percorso. */
    private function isLocalized(string $route): bool
    {
        $this->localizedRoutes ??= $this->buildLocalizedIndex();

        return $this->localizedRoutes[$route] ?? false;
    }

    /** @return array<string, bool> */
    private function buildLocalizedIndex(): array
    {
        $index = [];
        foreach ($this->router->getRouteCollection() as $name => $route) {
            $index[$name] = str_contains($route->getPath(), '{_locale}');
        }

        return $index;
    }

    /**
     * Nome del piano di un utente, o normalizzazione di un nome di piano gia'
     * noto ("PLUS", "PRO"). Accetta un utente, un nome di piano o null.
     */
    public static function planOf(User|string|null $u): string
    {
        $plan = $u instanceof User ? $u->getPlan() : $u;

        return \array_key_exists($plan ?? '', self::PLANS) ? $plan : 'FREE';
    }

    /**
     * Testo localizzato di una sfida: usa la lingua corrente, poi l'inglese.
     * Rispecchia ct() di src/services/challenges.ts.
     */
    public function challengeText(?Challenge $challenge, string $field): string
    {
        if (null === $challenge) {
            return '';
        }
        $i18n = $challenge->getI18n();
        $locale = $this->translator->getLocale();

        return (string) ($i18n[$locale][$field] ?? $i18n['en'][$field] ?? '');
    }

    private function firstPlanWith(string $feature): string
    {
        foreach (['PLUS', 'PRO'] as $plan) {
            if (self::FEATURES[$plan][$feature] ?? false) {
                return $plan;
            }
        }

        return 'PRO';
    }

    /** L'immagine di un profilo e' pubblica; la CDN e' usata solo quando configurata. */
    public function avatarUrl(User $u): string
    {
        if (!$u->getAvatarKey()) {
            return '';
        }

        return sprintf('%s/avatar/%s?v=%s', $this->cdnUrl, $u->getUsername(), substr($u->getAvatarKey(), 0, 8));
    }

    /** I media non pubblici restano serviti dall'applicazione, che controlla l'accesso. */
    public function mediaUrl(Photo $p, string $variant = 'full'): string
    {
        $public = 'PUBLIC' === $p->getVisibility() && !$p->isHidden();
        $prefix = $public ? $this->cdnUrl : '';

        return sprintf('%s/media/%s/%s', $prefix, $p->getId(), $variant);
    }

    public function initial(User $u): string
    {
        return mb_strtoupper(mb_substr(trim((string) $u->getName()), 0, 1) ?: '?');
    }

    public function timeAgo(\DateTimeInterface $date): string
    {
        $s = time() - $date->getTimestamp();
        if ($s < 60) {
            return $this->translator->trans('time.now');
        }
        if ($s < 3600) {
            return $this->translator->trans('time.min', ['%n%' => (int) round($s / 60)]);
        }
        if ($s < 86400) {
            return $this->translator->trans('time.hours', ['%n%' => (int) round($s / 3600)]);
        }
        if ($s < 30 * 86400) {
            return $this->translator->trans('time.days', ['%n%' => (int) round($s / 86400)]);
        }

        return $this->dateLong($date, year: true);
    }

    public function dateLong(\DateTimeInterface $date, bool $year = false): string
    {
        return $this->intlDate($date, $year ? 'd MMMM y' : 'd MMMM');
    }

    /**
     * Formatta una data in forma lunga localizzata. Se l'estensione `intl`
     * non e' installata, il polyfill di Symfony supporta solo la locale "en":
     * in quel caso si ripiega sull'inglese e, in ultima istanza, su un formato
     * numerico, senza mai interrompere il rendering.
     */
    private function intlDate(\DateTimeInterface $date, string $pattern): string
    {
        foreach (array_unique([$this->translator->getLocale(), 'en']) as $locale) {
            try {
                $formatter = new IntlDateFormatter(
                    $locale,
                    IntlDateFormatter::LONG,
                    IntlDateFormatter::NONE,
                    null,
                    null,
                    $pattern,
                );
                $out = $formatter->format($date);

                return false === $out ? $date->format('Y-m-d') : (string) $out;
            } catch (\Throwable) {
                // Locale non supportata dal polyfill: provo la successiva.
            }
        }

        return $date->format('Y-m-d');
    }

    /**
     * Dizionario JSON delle etichette usate dai componenti di chat, gia'
     * tradotto nella lingua del documento. Viene inserito nell'attributo
     * `i18n` e decodificato dai Web Component lato client.
     */
    public function chatI18n(): string
    {
        $out = [];
        foreach (self::CHAT_KEYS as $key) {
            $out[$key] = $this->translator->trans('messages.'.$key);
        }

        return json_encode($out, \JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    /** Mese e anno per esteso, per la riga "membro da ..." del profilo. */
    public function monthLong(\DateTimeInterface $date): string
    {
        return $this->intlDate($date, 'MMMM y');
    }

    /** Stato di una sfida rispetto all'istante corrente: open, upcoming o closed. */
    public function challengeStatus(?Challenge $challenge): string
    {
        if (null === $challenge) {
            return 'closed';
        }
        $now = new \DateTimeImmutable();
        if ($challenge->getStartsAt() > $now) {
            return 'upcoming';
        }
        if ($challenge->getEndsAt() < $now) {
            return 'closed';
        }

        return 'open';
    }

    /** URL assoluto di un media pubblico, per i metadati Open Graph. */
    public function absoluteMediaUrl(Photo $p): string
    {
        return rtrim($this->cdnUrl, '/').'/media/'.$p->getId().'/full';
    }

    /** Riga dei parametri di scatto ricavata dagli EXIF, come line() di src/services/exif.ts. */
    public function exifLine(?array $exif): string
    {
        if (null === $exif || [] === $exif) {
            return '';
        }
        $trim = static fn (float $n): string => (string) (float) number_format($n, 1, '.', '');
        $shutter = static function (?float $s) use ($trim): ?string {
            if (null === $s || $s <= 0) {
                return null;
            }

            return $s >= 1 ? $trim($s).' s' : '1/'.round(1 / $s).' s';
        };
        $focal = isset($exif['focal'])
            ? round((float) $exif['focal']).' mm'.(isset($exif['focal35']) && round((float) $exif['focal35']) !== round((float) $exif['focal']) ? ' ('.round((float) $exif['focal35']).' mm eq.)' : '')
            : null;
        $parts = array_filter([
            $shutter(isset($exif['shutter']) ? (float) $exif['shutter'] : null),
            isset($exif['aperture']) ? 'f/'.$trim((float) $exif['aperture']) : null,
            isset($exif['iso']) ? 'ISO '.round((float) $exif['iso']) : null,
            $focal,
        ]);

        return implode(' · ', $parts);
    }
}
