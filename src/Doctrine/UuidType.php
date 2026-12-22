<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Symfony\Bridge\Doctrine\Types\AbstractUidType;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Uid\Uuid;

/**
 * UUID portabile tra database.
 *
 * Su piattaforme con tipo GUID nativo (PostgreSQL) si comporta esattamente
 * come Symfony\Bridge\Doctrine\Types\UuidType, quindi nessun cambiamento in
 * produzione. Su piattaforme senza GUID nativo (es. SQLite usato per
 * l'anteprima locale) salva l'UUID come stringa RFC 4122 invece che come BLOB
 * binario: cosi' i parametri, che Doctrine lega come stringhe, combaciano con
 * la colonna e le query filtrano davvero i record (altrimenti liste vuote e
 * "No result was found for query").
 */
final class UuidType extends AbstractUidType
{
    public const NAME = 'uuid';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        if (self::hasNativeGuidType($platform)) {
            return parent::getSQLDeclaration($column, $platform);
        }

        return $platform->getStringTypeDeclarationSQL(['length' => 36]);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (self::hasNativeGuidType($platform)) {
            return parent::convertToDatabaseValue($value, $platform);
        }

        if ($value instanceof AbstractUid) {
            return $value->toRfc4122();
        }

        if (null === $value || '' === $value) {
            return null;
        }

        if (\is_string($value)) {
            return Uuid::fromString($value)->toRfc4122();
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    protected function getUidClass(): string
    {
        return Uuid::class;
    }

    /** Stessa semantica di Symfony\Bridge\Doctrine\Types\PlatformHelper (interno). */
    private static function hasNativeGuidType(AbstractPlatform $platform): bool
    {
        return $platform->getGuidTypeDeclarationSQL([]) !== $platform->getStringTypeDeclarationSQL(['fixed' => true, 'length' => 36]);
    }
}
