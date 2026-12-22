<?php

declare(strict_types=1);

namespace App\DependencyInjection\Compiler;

use App\Doctrine\QuotingSqlOutputWalker;
use Doctrine\ORM\Query;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Registra QuotingSqlOutputWalker come output walker predefinito per tutte le
 * query DQL, tramite un "default query hint" della Configuration dell'ORM.
 *
 * Serve perche' lo SqlWalker standard non quota le colonne FK delle
 * associazioni a valore singolo: senza questo walker le query DQL falliscono
 * su uno schema PostgreSQL con nomi in PascalCase/camelCase.
 */
final class DoctrineQuoteWalkerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $id = 'doctrine.orm.default_configuration';

        if (! $container->hasDefinition($id)) {
            return;
        }

        $container->getDefinition($id)->addMethodCall(
            'setDefaultQueryHint',
            [Query::HINT_CUSTOM_OUTPUT_WALKER, QuotingSqlOutputWalker::class],
        );
    }
}
