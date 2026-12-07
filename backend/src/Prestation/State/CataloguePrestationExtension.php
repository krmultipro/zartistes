<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

final class CataloguePrestationExtension implements QueryCollectionExtensionInterface
{
    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if ($operation?->getName() === 'api_prestations_catalogue') {
            $prestation = $queryBuilder->getRootAliases()[0];
            $artiste = $queryNameGenerator->generateJoinAlias('artiste');
            $queryBuilder->innerJoin($prestation.'.artiste', $artiste)
                ->addSelect($artiste)
                ->andWhere($prestation.'.estActif = true');
        }
    }
}
