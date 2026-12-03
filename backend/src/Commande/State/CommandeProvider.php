<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** @implements ProviderInterface<Commande> */
final readonly class CommandeProvider implements ProviderInterface
{
    public function __construct(private EntityManagerInterface $em, private Security $security)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Commande
    {
        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }

        $id = (int) $uriVariables['id'];
        if ($id > 2147483647) {
            return null;
        }

        return $this->em->createQuery(
            'SELECT c FROM App\Commande\Entity\Commande c JOIN c.prestation p
             WHERE c.id = :id AND c.estExterne = false AND (c.client = :utilisateur OR p.artiste = :utilisateur)'
        )->setParameter('id', $id)
            ->setParameter('utilisateur', $utilisateur)
            ->getOneOrNullResult();
    }
}
