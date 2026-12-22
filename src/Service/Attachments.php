<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Allegati caricati dagli utenti (per ora gli screenshot delle richieste di
 * assistenza). I file sono validati per tipo reale e conservati sul disco in
 * una sottocartella dedicata, fuori dai media delle fotografie.
 */
final class Attachments
{
    /** Dimensione massima accettata per un allegato (12 MB). */
    public const MAX_BYTES = 12 * 1024 * 1024;

    /** Estensione usata per ciascun tipo MIME accettato. */
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var array<string, string> Tipo di contenuto per estensione. */
    private const EXT_TYPE = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(private readonly string $storageDir)
    {
    }

    /** True quando il file supera la dimensione massima consentita. */
    public function tooBig(?UploadedFile $file): bool
    {
        return null !== $file && $file->getSize() > self::MAX_BYTES;
    }

    /** True quando il tipo reale del file e' tra quelli accettati. */
    public function accepts(?UploadedFile $file): bool
    {
        return null !== $file && null !== $this->extension($file);
    }

    /** Salva l'allegato e restituisce il nome del file, oppure null. */
    public function store(?UploadedFile $file): ?string
    {
        if (null === $file || null === ($ext = $this->extension($file))) {
            return null;
        }
        $dir = $this->directory();
        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return null;
        }
        $name = bin2hex(random_bytes(16)).'.'.$ext;
        $file->move($dir, $name);

        return $name;
    }

    /** Percorso assoluto dell'allegato, oppure null se il nome non e' valido. */
    public function resolve(string $name): ?string
    {
        if (1 !== preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
            return null;
        }
        $path = $this->directory().'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** Tipo di contenuto da dichiarare servendo l'allegato. */
    public function contentType(string $name): string
    {
        return self::EXT_TYPE[pathinfo($name, \PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    private function directory(): string
    {
        return rtrim($this->storageDir, '/').'/support';
    }

    private function extension(UploadedFile $file): ?string
    {
        return self::MIME_EXT[(string) $file->getMimeType()] ?? null;
    }
}
