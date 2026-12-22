<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\SqlOutputWalker;

use function strrpos;
use function substr;

/**
 * Output walker che quota anche la colonna di chiave esterna delle
 * associazioni a valore singolo.
 *
 * Lo SqlWalker standard (Doctrine\ORM\Query\SqlWalker::walkPathExpression)
 * emette il nome della colonna FK SENZA passare dalla QuoteStrategy: con uno
 * schema in PascalCase/camelCase (es. "photoId") PostgreSQL lo abbassa a
 * minuscolo e la query fallisce con "column ... does not exist".
 *
 * Esempio: `WHERE c.photo = p` genera `c2_."photoId" = p.id` invece di
 * `c2_.photoId = p.id`.
 */
final class QuotingSqlOutputWalker extends SqlOutputWalker
{
    public function walkPathExpression(PathExpression $pathExpr): string
    {
        $sql = parent::walkPathExpression($pathExpr);

        if ($pathExpr->type === PathExpression::TYPE_SINGLE_VALUED_ASSOCIATION) {
            $platform = $this->getConnection()->getDatabasePlatform();

            // Il walker standard appende la colonna FK (eventualmente
            // preceduta dall'alias tabella) senza quotatura: la quotiamo.
            $pos    = strrpos($sql, '.');
            $prefix = false === $pos ? '' : substr($sql, 0, $pos + 1);
            $column = false === $pos ? $sql : substr($sql, $pos + 1);

            $sql = $prefix . $platform->quoteSingleIdentifier($column);
        }

        return $sql;
    }
}
