<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\DefaultQuoteStrategy;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Mapping\ManyToManyOwningSideMapping;

/**
 * Strategia di quotatura che mette SEMPRE tra virgolette gli identificatori.
 *
 * Lo schema (ereditato dal progetto Node/Prisma) usa nomi PascalCase per le
 * tabelle (es. "Photo", "Reaction", "User") e camelCase per le colonne
 * (es. "photoId", "createdAt"). PostgreSQL abbassa a minuscolo gli
 * identificatori NON quotati: senza questa strategia Doctrine creerebbe le
 * tabelle come "photo"/"reaction" e tutte le query SQL native (che usano nomi
 * quotati) fallirebbero con "relation ... does not exist".
 */
final class QuotingStrategy extends DefaultQuoteStrategy
{
    public function getColumnName(string $fieldName, ClassMetadata $class, AbstractPlatform $platform): string
    {
        return $platform->quoteSingleIdentifier($class->fieldMappings[$fieldName]->columnName);
    }

    public function getTableName(ClassMetadata $class, AbstractPlatform $platform): string
    {
        $tableName = $platform->quoteSingleIdentifier($class->table['name']);

        if (! empty($class->table['schema'])) {
            return $platform->quoteSingleIdentifier($class->table['schema']) . '.' . $tableName;
        }

        return $tableName;
    }

    /**
     * {@inheritDoc}
     */
    public function getSequenceName(array $definition, ClassMetadata $class, AbstractPlatform $platform): string
    {
        return $platform->quoteSingleIdentifier($definition['sequenceName']);
    }

    public function getJoinColumnName(JoinColumnMapping $joinColumn, ClassMetadata $class, AbstractPlatform $platform): string
    {
        return $platform->quoteSingleIdentifier($joinColumn->name);
    }

    public function getReferencedJoinColumnName(
        JoinColumnMapping $joinColumn,
        ClassMetadata $class,
        AbstractPlatform $platform,
    ): string {
        return $platform->quoteSingleIdentifier($joinColumn->referencedColumnName);
    }

    public function getJoinTableName(
        ManyToManyOwningSideMapping $association,
        ClassMetadata $class,
        AbstractPlatform $platform,
    ): string {
        $tableName = $platform->quoteSingleIdentifier($association->joinTable->name);

        if (isset($association->joinTable->schema)) {
            return $platform->quoteSingleIdentifier($association->joinTable->schema) . '.' . $tableName;
        }

        return $tableName;
    }

    /**
     * {@inheritDoc}
     */
    public function getIdentifierColumnNames(ClassMetadata $class, AbstractPlatform $platform): array
    {
        $quotedColumnNames = [];

        foreach ($class->identifier as $fieldName) {
            if (isset($class->fieldMappings[$fieldName])) {
                $quotedColumnNames[] = $this->getColumnName($fieldName, $class, $platform);

                continue;
            }

            // Campo identificatore definito tramite associazione (es. Reaction, Follow).
            $assoc = $class->associationMappings[$fieldName];
            foreach ($assoc->joinColumns as $joinColumn) {
                $quotedColumnNames[] = $platform->quoteSingleIdentifier($joinColumn->name);
            }
        }

        return $quotedColumnNames;
    }
}
