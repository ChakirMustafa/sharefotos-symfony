<?php

declare(strict_types=1);

namespace App\Service\Translation;

/**
 * Contratto per un motore di traduzione del contenuto degli utenti.
 * L'implementazione reale (AI) non e' ancora configurata in Symfony.
 */
interface TranslationProviderInterface
{
    /**
     * Traduce `$text` da `$from` a `$to`. Ritorna `null` quando la traduzione
     * non e' disponibile (nessun provider configurato o errore).
     */
    public function translate(?string $text, string $from, string $to): ?string;
}
