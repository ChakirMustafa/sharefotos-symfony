<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Criteri di valutazione del coach: le quattro competenze, la scheda di
 * controllo (rubrica), i problemi ricorrenti e il focus per genere. E' il
 * porting di src/lib/catalog.ts del progetto Node (parti usate dal coach).
 */
final class Skills
{
    /** Le quattro competenze valutate, nell'ordine mostrato. */
    public const SKILLS = ['composition', 'light', 'impact', 'technique'];

    /** Colore del grafico di avanzamento di ciascuna competenza. */
    public const COLORS = ['composition' => '#c8ff3d', 'light' => '#ffb547', 'impact' => '#ff4f8b', 'technique' => '#5cc8ff'];

    /** Competenze usate nelle istruzioni delle esercitazioni (nomi italiani). */
    public const EX_SKILLS = ['composizione', 'luce', 'impatto', 'tecnica'];

    /** Voci della rubrica: per ogni competenza, i criteri verificati. */
    public const RUBRIC = [
        'composition' => [
            'subject' => 'There is one clear main subject the eye finds immediately',
            'placement' => 'The subject placement (thirds, centre, edge) is a deliberate choice that works',
            'edges' => 'The frame edges are clean: nothing cut awkwardly, no distracting elements at the border',
            'lines' => 'Horizon and verticals are straight (or tilted clearly on purpose) and lines lead into the image',
        ],
        'light' => [
            'exposure' => 'Exposure is right for the scene: no important highlights blown or shadows crushed',
            'quality' => 'The light quality (direction, hardness) suits the subject and shapes volume',
            'on_subject' => 'The brightest or most contrasted area is on the subject, not elsewhere',
        ],
        'impact' => [
            'story' => 'The photo conveys a mood, story or idea beyond documenting the scene',
            'simplicity' => 'The frame contains only what supports the idea: no clutter',
            'moment' => 'Timing, gesture or viewpoint makes it more than an ordinary snapshot',
        ],
        'technique' => [
            'focus' => 'Focus is on the right point (eyes, main subject)',
            'steady' => 'No unintended camera shake or motion blur',
            'clean' => 'Noise, colour cast and white balance are under control',
        ],
    ];

    /**
     * Problemi ricorrenti: competenza italiana di riferimento e descrizione.
     * La chiave e' anche quella della traduzione "issue.<chiave>".
     */
    public const ISSUES = [
        'no_subject' => ['composizione', 'no clear main subject'],
        'centered' => ['composizione', 'subject placed in the centre without a reason'],
        'horizon' => ['composizione', 'tilted horizon or converging verticals'],
        'edges' => ['composizione', 'distracting or awkwardly cut elements at the frame edges'],
        'clutter' => ['impatto', 'busy background competing with the subject'],
        'flat_light' => ['luce', 'flat light without direction'],
        'highlights' => ['luce', 'blown highlights'],
        'shadows' => ['luce', 'crushed, too dark shadows'],
        'color_cast' => ['luce', 'colour cast / wrong white balance'],
        'focus' => ['tecnica', 'missed focus'],
        'shake' => ['tecnica', 'camera shake or unwanted motion blur'],
        'noise' => ['tecnica', 'visible noise'],
    ];

    /** Lezione dell'Academy consigliata per ciascun problema. */
    public const ISSUE_LESSON = [
        'no_subject' => 'creare-impatto',
        'centered' => 'regola-dei-terzi-e-oltre',
        'horizon' => 'linee-guida-e-profondita',
        'edges' => 'regola-dei-terzi-e-oltre',
        'clutter' => 'creare-impatto',
        'flat_light' => 'leggere-la-luce',
        'highlights' => 'esposizione-senza-paura',
        'shadows' => 'esposizione-senza-paura',
        'color_cast' => 'leggere-la-luce',
        'focus' => 'esposizione-senza-paura',
        'shake' => 'esposizione-senza-paura',
        'noise' => 'esposizione-senza-paura',
    ];

    /** Criteri specifici del genere, usati dal prompt del coach. */
    public const GENRE_FOCUS = [
        'landscape' => 'depth (foreground / middle ground / background), horizon line, quality of light (golden/blue hour), dynamic range, edge-to-edge sharpness',
        'nature' => 'depth of field, subject isolation, background, sharpness on the key point, diffused light',
        'animals' => 'sharp eyes, eye level with the animal, behaviour and moment, clean background, respect and distance',
        'people' => 'light on the face (direction, softness, catchlights), focus on the eyes, expression, background and separation, cropping at joints',
        'nude' => 'shape and line of the body, light that models volume, tasteful framing, honest skin tones, rapport and consent',
        'street' => 'decisive moment, gesture and story, geometry and layers, handling of shadows, distance to the subject, respect for the people portrayed',
        'reportage' => 'storytelling, sequence and context, decisive moments, ethical distance, accurate captions',
        'architecture' => 'verticals and perspective, symmetry or tension, repetition of shapes, raking light on textures, clean edges',
        'technique' => 'clarity of the machine or process, isolation from the background, reflections and metal, scale and context',
        'still-life' => 'arrangement and styling, controlled light and reflections, colour harmony, texture, clean background',
        'sport' => 'peak action, freezing or panning motion, timing, emotion, framing that leaves room for movement',
        'events' => 'decisive moments, emotion and interaction, difficult or mixed light, telling the story of the event',
        'travel' => 'sense of place, storytelling, cultural elements, people and context, avoiding the generic postcard',
        'night' => 'noise and ISO, stability/camera shake, highlight handling, white balance with mixed light, atmosphere',
        'black-and-white' => 'tonal contrast, tone separation, texture, shape and graphic quality, full range from black to white',
        'creative' => 'clarity of the idea, intentional technique, coherence of colour and form, originality, craft of the edit',
        'ki' => 'clarity of the idea behind the prompt, coherence and artefacts, plausibility of light and anatomy, honest labelling as AI-made',
    ];

    /**
     * Punteggio 20..95 a partire dai criteri superati della rubrica.
     *
     * @param array<string, array<string, bool>> $rubric
     *
     * @return array<string, int>
     */
    public static function scoresFromRubric(array $rubric): array
    {
        $out = [];
        foreach (self::SKILLS as $skill) {
            $keys = array_keys(self::RUBRIC[$skill]);
            $passed = \count(array_filter($keys, static fn (string $c): bool => (bool) ($rubric[$skill][$c] ?? false)));
            $out[$skill] = (int) round(20 + (75 * $passed) / \count($keys));
        }

        return $out;
    }

    /** Fascia di merito di un punteggio: base, good o advanced. */
    public static function grade(int $score): string
    {
        return $score >= 80 ? 'advanced' : ($score >= 50 ? 'good' : 'base');
    }
}
