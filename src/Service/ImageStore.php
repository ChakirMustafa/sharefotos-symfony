<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Immagini delle fotografie e degli avatar.
 *
 * In questo ambiente PHP non sono disponibili le estensioni gd/imagick, quindi
 * i file vengono conservati nell'originale (jpeg, png o webp) senza conversione
 * ne' ridimensionamento; le dimensioni si leggono con getimagesize(). MediaController
 * serve il file trovato dichiarando il tipo reale.
 */
final class ImageStore
{
    /** Dimensione massima accettata per un'immagine (12 MB). */
    public const MAX_BYTES = 12 * 1024 * 1024;

    /** Estensione salvata per ciascun tipo MIME accettato. */
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** Estensioni possibili di un file salvato, in ordine di ricerca. */
    public const EXTENSIONS = ['webp', 'jpg', 'png'];

    public function __construct(private readonly string $storageDir)
    {
    }

    /** True quando il file e' di tipo accettato e non troppo grande. */
    public function acceptable(?UploadedFile $file): bool
    {
        return null !== $file && null !== $this->extension($file) && $file->getSize() <= self::MAX_BYTES;
    }

    /**
     * Salva l'immagine caricata e ne restituisce chiave, dimensioni ed EXIF.
     *
     * @return array{key: string, width: ?int, height: ?int, exif: ?array}|null
     */
    public function store(?UploadedFile $file): ?array
    {
        if (null === $file || null === ($ext = $this->extension($file))) {
            return null;
        }
        $gps = $this->readGps($file);
        $exif = $this->readExif($file);

        $key = Uuid::v7()->toRfc4122();
        if (!$this->place($file, $key.'.'.$ext)) {
            return null;
        }
        [$width, $height] = $this->dimensions($this->path($key, $ext));
        if (null !== $gps) {
            $exif = ($exif ?? []) + ['gps' => $gps];
        }

        return ['key' => $key, 'width' => $width, 'height' => $height, 'exif' => $exif];
    }

    /** Salva un avatar; il ritaglio non e' applicabile senza le librerie grafiche. */
    public function storeAvatar(?UploadedFile $file): ?string
    {
        if (null === $file || null === ($ext = $this->extension($file))) {
            return null;
        }
        $key = Uuid::v7()->toRfc4122();

        return $this->place($file, $key.'.'.$ext) ? $key : null;
    }

    /**
     * Coordinate GPS lette dall'immagine caricata; null se non disponibili.
     * Senza l'estensione exif di PHP non e' possibile leggerle.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function readGps(?UploadedFile $file): ?array
    {
        return null;
    }

    /**
     * Impostazioni di scatto lette dall'immagine. Senza l'estensione exif di
     * PHP non e' possibile leggerle.
     *
     * @return array<string, mixed>|null
     */
    public function readExif(?UploadedFile $file): ?array
    {
        return null;
    }

    /** Rimuove tutte le versioni (originale, miniatura, filigrana) di una chiave. */
    public function remove(string $key): void
    {
        if (1 !== preg_match('/^[a-zA-Z0-9-]+$/', $key)) {
            return;
        }
        foreach (['', '_t', '_w'] as $suffix) {
            foreach (self::EXTENSIONS as $ext) {
                $path = $this->path($key.$suffix, $ext);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /** Percorso assoluto di un file salvato. */
    private function path(string $name, string $ext): string
    {
        return sprintf('%s/%s.%s', $this->directory(), $name, $ext);
    }

    /** Sposta il file caricato nella cartella dei media. */
    private function place(UploadedFile $file, string $name): bool
    {
        $dir = $this->directory();
        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return false;
        }
        $file->move($dir, $name);

        return true;
    }

    /**
     * Larghezza e altezza dell'immagine, oppure [null, null].
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function dimensions(string $path): array
    {
        $size = @getimagesize($path);
        if (!\is_array($size)) {
            return [null, null];
        }

        return [(int) $size[0], (int) $size[1]];
    }

    private function directory(): string
    {
        return rtrim($this->storageDir, '/');
    }

    private function extension(UploadedFile $file): ?string
    {
        return self::MIME_EXT[(string) $file->getMimeType()] ?? null;
    }
}
