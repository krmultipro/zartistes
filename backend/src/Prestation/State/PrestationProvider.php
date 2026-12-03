<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Prestation\Entity\Prestation;
use Doctrine\ORM\EntityManagerInterface;

/** @implements ProviderInterface<Prestation> */
final class PrestationProvider implements ProviderInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Prestation
    {
        $id = (int) $uriVariables['id'];
        // La colonne PostgreSQL est un INTEGER signé sur 32 bits.
        if ($id > 2147483647) {
            return null;
        }

        return $this->em->getRepository(Prestation::class)->findOneBy([
            'id' => $id,
            'estActif' => true,
        ]);
    }
}
