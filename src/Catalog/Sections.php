<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Albero delle sottocategorie fotografiche. Ogni foto memorizza il proprio
 * percorso, ad esempio "sky.sunrise-sunset" nel genere "landscape".
 * E' il porting di src/lib/categories.ts del progetto Node.
 */
final class Sections
{
    /**
     * Sottosezioni per genere, a profondita' arbitraria. Ogni voce ha una
     * chiave tecnica (`key`) e, opzionalmente, le sotto-voci (`children`).
     *
     * @var array<string, list<array{key: string, children?: list<array<string, mixed>>}>>
     */
    public const TREE = [
        'landscape' => [
            ['key' => 'mountains'],
            ['key' => 'coast'],
            ['key' => 'lakes-rivers'],
            ['key' => 'forests'],
            ['key' => 'countryside'],
            ['key' => 'desert'],
            ['key' => 'islands'],
            ['key' => 'sky', 'children' => [
                ['key' => 'sunrise-sunset'],
                ['key' => 'clouds'],
                ['key' => 'aurora'],
            ]],
            ['key' => 'seasons', 'children' => [
                ['key' => 'spring'],
                ['key' => 'summer'],
                ['key' => 'autumn'],
                ['key' => 'winter'],
            ]],
        ],
        'nature' => [
            ['key' => 'plants', 'children' => [
                ['key' => 'flowers'],
                ['key' => 'trees'],
                ['key' => 'fungi'],
            ]],
            ['key' => 'macro', 'children' => [
                ['key' => 'insects'],
                ['key' => 'drops'],
            ]],
            ['key' => 'water', 'children' => [
                ['key' => 'waterfalls'],
                ['key' => 'underwater'],
                ['key' => 'ice'],
            ]],
            ['key' => 'rocks'],
        ],
        'animals' => [
            ['key' => 'birds'],
            ['key' => 'wildlife'],
            ['key' => 'pets', 'children' => [
                ['key' => 'dogs'],
                ['key' => 'cats'],
            ]],
            ['key' => 'reptiles'],
            ['key' => 'marine'],
            ['key' => 'farm'],
        ],
        'people' => [
            ['key' => 'portrait', 'children' => [
                ['key' => 'studio'],
                ['key' => 'environmental'],
                ['key' => 'children'],
            ]],
            ['key' => 'fashion'],
            ['key' => 'family'],
            ['key' => 'self-portrait'],
            ['key' => 'groups'],
        ],
        'nude' => [
            ['key' => 'art'],
            ['key' => 'studio'],
            ['key' => 'outdoor'],
            ['key' => 'erotic'],
            ['key' => 'body-art', 'children' => [
                ['key' => 'bodypainting'],
                ['key' => 'tattoos'],
            ]],
            ['key' => 'fetish'],
            ['key' => 'underwater'],
            ['key' => 'light-shadow'],
            ['key' => 'backstage'],
        ],
        'street' => [
            ['key' => 'life'],
            ['key' => 'people'],
            ['key' => 'light-shadow'],
            ['key' => 'geometry'],
            ['key' => 'markets'],
            ['key' => 'transport'],
            ['key' => 'night'],
        ],
        'reportage' => [
            ['key' => 'news'],
            ['key' => 'society'],
            ['key' => 'work'],
            ['key' => 'culture'],
            ['key' => 'environment'],
            ['key' => 'conflict'],
        ],
        'architecture' => [
            ['key' => 'modern'],
            ['key' => 'historic', 'children' => [
                ['key' => 'churches'],
                ['key' => 'castles'],
            ]],
            ['key' => 'interiors'],
            ['key' => 'bridges'],
            ['key' => 'skyline'],
            ['key' => 'industrial'],
            ['key' => 'details'],
        ],
        'technique' => [
            ['key' => 'vehicles'],
            ['key' => 'aviation'],
            ['key' => 'rail'],
            ['key' => 'ships'],
            ['key' => 'machines'],
            ['key' => 'macro'],
        ],
        'still-life' => [
            ['key' => 'food'],
            ['key' => 'products'],
            ['key' => 'objects'],
            ['key' => 'tabletop'],
            ['key' => 'minimal'],
        ],
        'sport' => [
            ['key' => 'ball'],
            ['key' => 'athletics'],
            ['key' => 'motorsport'],
            ['key' => 'water'],
            ['key' => 'winter'],
            ['key' => 'outdoor'],
            ['key' => 'cycling'],
        ],
        'events' => [
            ['key' => 'concerts'],
            ['key' => 'weddings'],
            ['key' => 'festivals'],
            ['key' => 'stage'],
            ['key' => 'parties'],
        ],
        'travel' => [
            ['key' => 'europe'],
            ['key' => 'asia'],
            ['key' => 'africa'],
            ['key' => 'americas'],
            ['key' => 'oceania'],
            ['key' => 'cities'],
            ['key' => 'people-culture'],
            ['key' => 'reportage'],
        ],
        'night' => [
            ['key' => 'city'],
            ['key' => 'stars', 'children' => [
                ['key' => 'milky-way'],
                ['key' => 'trails'],
                ['key' => 'moon'],
            ]],
            ['key' => 'light-painting'],
            ['key' => 'fireworks'],
            ['key' => 'blue-hour'],
            ['key' => 'long-exposure'],
        ],
        'black-and-white' => [
            ['key' => 'portrait'],
            ['key' => 'street'],
            ['key' => 'landscape'],
            ['key' => 'architecture'],
            ['key' => 'fine-art'],
            ['key' => 'still-life'],
        ],
        'creative' => [
            ['key' => 'abstract'],
            ['key' => 'motion'],
            ['key' => 'multiple'],
            ['key' => 'composites'],
            ['key' => 'infrared'],
            ['key' => 'film'],
            ['key' => 'minimal'],
            ['key' => 'textures'],
        ],
        'ki' => [
            ['key' => 'generated', 'children' => [
                ['key' => 'landscape'],
                ['key' => 'portrait'],
                ['key' => 'animals'],
                ['key' => 'fantasy'],
            ]],
            ['key' => 'surreal'],
            ['key' => 'montage'],
            ['key' => 'illustration'],
            ['key' => 'rendering'],
            ['key' => 'upscale'],
            ['key' => 'experiments'],
        ],
    ];

    /**
     * Tutti i percorsi validi di un genere, i genitori prima dei figli.
     *
     * @param list<array<string, mixed>>|null $list
     *
     * @return list<string>
     */
    public static function paths(string $genre, ?array $list = null, string $prefix = ''): array
    {
        $list ??= self::TREE[$genre] ?? [];
        $paths = [];
        foreach ($list as $node) {
            $path = $prefix.$node['key'];
            $paths[] = $path;
            foreach (self::paths($genre, $node['children'] ?? [], $path.'.') as $child) {
                $paths[] = $child;
            }
        }

        return $paths;
    }

    public static function isSection(string $genre, string $path): bool
    {
        return \in_array($path, self::paths($genre), true);
    }

    /**
     * Il percorso e tutti i suoi genitori, dall'alto: "sky.sunrise-sunset"
     * restituisce ["sky", "sky.sunrise-sunset"].
     *
     * @return list<string>
     */
    public static function trail(string $path): array
    {
        $parts = explode('.', $path);
        $trail = [];
        foreach ($parts as $i => $_) {
            $trail[] = implode('.', \array_slice($parts, 0, $i + 1));
        }

        return $trail;
    }

    /** @return array<string, mixed>|null */
    public static function at(string $genre, string $path): ?array
    {
        $list = self::TREE[$genre] ?? [];
        $found = null;
        foreach (explode('.', $path) as $key) {
            $found = null;
            foreach ($list as $node) {
                if ($node['key'] === $key) {
                    $found = $node;
                    break;
                }
            }
            if (null === $found) {
                return null;
            }
            $list = $found['children'] ?? [];
        }

        return $found;
    }
}
