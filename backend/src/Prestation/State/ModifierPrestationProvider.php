<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Authentification\Entity\Utilisateur;
use App\Prestation\Entity\Prestation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** @implements ProviderInterface<Prestation> */
final readonly class ModifierPrestationProvider implements ProviderInterface
{
    public function __construct(private EntityManagerInterface $em, private Security $security)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Prestation
    {
        return $this->chercher($uriVariables['id'] ?? null);
    }

    public function chercher(mixed $id, bool $verrouiller = false): ?Prestation
    {
        $artiste = $this->security->getUser();
        if (!$artiste instanceof Utilisateur || !$this->security->isGranted('ROLE_ARTISTE')) {
            throw new AccessDeniedHttpException();
        }

        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($id === false) {
            return null;
        }

        $query = $this->em->createQuery('SELECT p FROM App\Prestation\Entity\Prestation p WHERE p.id = :id AND p.artiste = :artiste')
            ->setParameter('id', $id)
            ->setParameter('artiste', $artiste);
        if ($verrouiller) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getOneOrNullResult();
    }
}
