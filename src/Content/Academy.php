<?php

declare(strict_types=1);

namespace App\Content;

/**
 * Lezioni dell'Academy: contenuti editoriali localizzati letti da
 * content/academy.json. E' il porting di src/services/academy.ts del progetto
 * Node, con la stessa struttura dati (una voce per slug, una lingua per voce).
 */
final class Academy
{
    /** Competenza tecnica a cui appartiene ciascuna lezione. */
    public const SKILL_OF = [
        'composizione' => 'composition',
        'luce' => 'light',
        'impatto' => 'impact',
        'tecnica' => 'technique',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $lessons = null;

    public function __construct(private readonly string $contentDir)
    {
    }

    /**
     * Una lezione nella lingua richiesta, con il ripiego sull'inglese.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $slug, string $locale): ?array
    {
        $lesson = $this->lessons()[$slug] ?? null;
        if (null === $lesson) {
            return null;
        }
        $text = $lesson[$locale] ?? $lesson['en'] ?? [];

        return [
            'slug' => $slug,
            'skill' => $lesson['skill'],
            'minutes' => $lesson['minutes'],
            'title' => $text['title'] ?? '',
            'intro' => $text['intro'] ?? '',
            'sections' => $text['sections'] ?? [],
            'exercise' => $text['exercise'] ?? '',
        ];
    }

    /**
     * Tutte le lezioni nella lingua richiesta.
     *
     * @return list<array<string, mixed>>
     */
    public function all(string $locale): array
    {
        $lessons = [];
        foreach (array_keys($this->lessons()) as $slug) {
            $found = $this->find($slug, $locale);
            if (null !== $found) {
                $lessons[] = $found;
            }
        }

        return $lessons;
    }

    /** Competenza tecnica di una lezione: "composizione" -> "composition". */
    public function skill(string $skill): string
    {
        return self::SKILL_OF[$skill] ?? $skill;
    }

    /**
     * Gli slug di tutte le lezioni, nell'ordine del file dei contenuti.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        return array_keys($this->lessons());
    }

    /** @return array<string, array<string, mixed>> */
    private function lessons(): array
    {
        return $this->lessons ??= json_decode(
            (string) file_get_contents($this->contentDir.'/academy.json'),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );
    }
}
