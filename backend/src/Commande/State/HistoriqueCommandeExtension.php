<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class HistoriqueCommandeExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if ($resourceClass !== Commande::class) {
            return;
        }
        $compte = $this->security->getUser();
        if (!$compte instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }

        $commande = $queryBuilder->getRootAliases()[0];
        $queryBuilder->andWhere($commande.'.estExterne = false')->setParameter('compte', $compte);
        if ($operation?->getParameters()?->get('vue')->getValue('achats') === 'recues') {
            $queryBuilder->join($commande.'.prestation', 'offre')->andWhere('offre.artiste = :compte');
        } else {
            $queryBuilder->andWhere($commande.'.client = :compte');
        }
    }
}
