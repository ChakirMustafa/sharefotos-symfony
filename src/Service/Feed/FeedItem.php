<?php

declare(strict_types=1);

namespace App\Service\Feed;

use App\Entity\Photo;

/**
 * Una foto del feed con i dati che servono a disegnarla: reazioni, commenti,
 * se l'utente corrente ha reagito o l'ha salvata, se segue l'autore.
 */
final class FeedItem
{
    /**
     * @param list<string> $top reazioni piu' frequenti, dalla piu' usata
     */
    public function __construct(
        public readonly Photo $photo,
        public readonly int $likes = 0,
        public readonly array $top = [],
        public readonly ?string $mine = null,
        public readonly int $comments = 0,
        public readonly bool $saved = false,
        public readonly bool $following = false,
        public readonly bool $critiqueOpen = false,
        public readonly bool $spotlight = false,
        public readonly bool $welcome = false,
    ) {
    }
}
