<?php

declare(strict_types=1);

namespace App\Notification\State;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Notification\Entity\Notification;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class NotificationsDestinataireExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if ($resourceClass !== Notification::class) {
            return;
        }
        $destinataire = $this->security->getUser();
        if (!$destinataire instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }

        $queryBuilder->andWhere($queryBuilder->getRootAliases()[0].'.destinataire = :destinataire')
            ->setParameter('destinataire', $destinataire);
    }
}
