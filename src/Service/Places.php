<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Geotagging di una fotografia: modalita' di pubblicazione del luogo e
 * arrotondamento delle coordinate. Rispecchia src/services/places.ts.
 *
 * I luoghi approssimati vengono salvati arrotondati a circa un chilometro,
 * cosi' il punto esatto non lascia mai il caricamento.
 */
final class Places
{
    /** Modalita' ammesse per mostrare il luogo di una foto. */
    public const MODES = ['off', 'approx', 'exact'];

    /** Normalizza un valore di modulo in una modalita' valida. */
    public static function mode(mixed $value): string
    {
        return \is_string($value) && \in_array($value, self::MODES, true) ? $value : 'off';
    }

    /**
     * Coordinate geografiche da latitudine e longitudine grezze; null quando
     * mancano o non sono valide.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function coords(mixed $lat, mixed $lng): ?array
    {
        if (null === $lat || null === $lng || '' === $lat || '' === $lng) {
            return null;
        }
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        $c = ['lat' => (float) $lat, 'lng' => (float) $lng];

        return self::valid($c['lat'], $c['lng']) ? $c : null;
    }

    /**
     * Valori da salvare sulla foto in base alla modalita' scelta.
     *
     * @param array{lat: float, lng: float}|null $coords
     *
     * @return array{lat: ?float, lng: ?float, geoExact: bool, place: ?string}
     */
    public static function data(string $mode, ?array $coords, string $place): array
    {
        $name = '' === mb_substr($place, 0, 80) ? null : mb_substr($place, 0, 80);
        if ('off' === $mode || null === $coords || !self::valid($coords['lat'], $coords['lng'])) {
            return ['lat' => null, 'lng' => null, 'geoExact' => false, 'place' => 'off' === $mode ? null : $name];
        }
        $factor = 'exact' === $mode ? 1e5 : 1e2;

        return [
            'lat' => round($coords['lat'] * $factor) / $factor,
            'lng' => round($coords['lng'] * $factor) / $factor,
            'geoExact' => 'exact' === $mode,
            'place' => $name,
        ];
    }

    private static function valid(float $lat, float $lng): bool
    {
        return is_finite($lat) && is_finite($lng)
            && abs($lat) <= 90 && abs($lng) <= 180
            && (0.0 !== $lat || 0.0 !== $lng);
    }
}
