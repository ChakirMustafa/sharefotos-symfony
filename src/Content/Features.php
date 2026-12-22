<?php

declare(strict_types=1);

namespace App\Content;

/**
 * Contenuto della pagina "Funzioni": cinque schede, ognuna con le proprie voci.
 * I testi vivono nei file di traduzione sotto features.<chiave>.t / .d.
 * E' il porting di src/content/features.ts, con le rotte al posto degli URL.
 */
final class Features
{
    /**
     * @var list<array{key: string, features: list<array{key: string, route: string, params?: array<string, string>, pro?: bool}>}>
     */
    public const TABS = [
        [
            'key' => 'share',
            'features' => [
                ['key' => 'feed', 'route' => 'app_feed'],
                ['key' => 'post', 'route' => 'app_upload'],
                ['key' => 'react', 'route' => 'app_feed'],
                ['key' => 'save', 'route' => 'app_saved'],
                ['key' => 'explore', 'route' => 'app_explore'],
                ['key' => 'search', 'route' => 'app_explore'],
                ['key' => 'map', 'route' => 'app_map'],
                ['key' => 'translate', 'route' => 'app_explore'],
            ],
        ],
        [
            'key' => 'learn',
            'features' => [
                ['key' => 'coach', 'route' => 'app_coach'],
                ['key' => 'exercises', 'route' => 'app_coach'],
                ['key' => 'verify', 'route' => 'app_me', 'pro' => true],
                ['key' => 'memory', 'route' => 'app_coach', 'pro' => true],
                ['key' => 'chat', 'route' => 'app_coach', 'pro' => true],
                ['key' => 'series', 'route' => 'app_series'],
                ['key' => 'wrapped', 'route' => 'app_wrapped'],
                ['key' => 'critique', 'route' => 'app_critique'],
                ['key' => 'academy', 'route' => 'app_academy'],
            ],
        ],
        [
            'key' => 'community',
            'features' => [
                ['key' => 'follow', 'route' => 'app_explore'],
                ['key' => 'friends', 'route' => 'app_friends'],
                ['key' => 'messages', 'route' => 'app_messages'],
                ['key' => 'notifications', 'route' => 'app_notifications'],
                ['key' => 'challenges', 'route' => 'app_challenges'],
                ['key' => 'voting', 'route' => 'app_candidates'],
                ['key' => 'light', 'route' => 'app_light'],
                ['key' => 'welcome', 'route' => 'app_feed', 'params' => ['tab' => 'welcome']],
            ],
        ],
        [
            'key' => 'pro',
            'features' => [
                ['key' => 'portfolio', 'route' => 'app_portfolio'],
                ['key' => 'licenses', 'route' => 'app_me'],
                ['key' => 'watermark', 'route' => 'app_me'],
                ['key' => 'places', 'route' => 'app_map'],
                ['key' => 'plan', 'route' => 'app_pricing'],
            ],
        ],
        [
            'key' => 'account',
            'features' => [
                ['key' => 'profile', 'route' => 'app_settings'],
                ['key' => 'mail', 'route' => 'app_settings'],
                ['key' => 'look', 'route' => 'app_settings'],
                ['key' => 'data', 'route' => 'app_settings'],
                ['key' => 'report', 'route' => 'app_explore'],
            ],
        ],
    ];
}
