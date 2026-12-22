<?php

declare(strict_types=1);

namespace App\Service\Translation;

/**
 * Nessun motore di traduzione configurato: il contenuto resta nella sua lingua
 * originale e nulla viene scritto nella cache.
 */
final class NullTranslationProvider implements TranslationProviderInterface
{
    public function translate(?string $text, string $from, string $to): ?string
    {
        return null;
    }
}
