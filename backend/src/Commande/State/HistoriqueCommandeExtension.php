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
use Symfony\Component\Clock\Clock;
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
        $vue = $operation?->getParameters()?->get('vue')->getValue('achats');
        $queryBuilder->join($commande.'.prestation', 'offre')->addSelect('offre')->setParameter('compte', $compte);
        if (in_array($vue, ['recues', 'recues_en_cours'], true)) {
            $queryBuilder->andWhere('offre.artiste = :compte');
        } else {
            $queryBuilder->andWhere($commande.'.client = :compte');
        }

        if ($vue === 'recues_en_cours') {
            if (!$this->security->isGranted('ROLE_ARTISTE')) {
                throw new AccessDeniedHttpException();
            }
            // Une demande externe se poursuit par e-mail et n'a pas de statut interne.
            $queryBuilder->andWhere(
                "$commande.estExterne = true"
                ." OR ($commande.statut IN ('DEMANDE', 'PROPOSITION') AND ($commande.expireLe IS NULL OR $commande.expireLe > :maintenant))"
                ." OR $commande.statut IN ('EN_FIL_ATTENTE', 'EN_COURS')"
            )->setParameter('maintenant', Clock::get()->now());
        }
    }
}
