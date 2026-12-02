<?php

declare(strict_types=1);

namespace App\Prestation\Repository;

use App\Prestation\Entity\ChampSupplementaire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChampSupplementaire> */
final class ChampSupplementaireRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChampSupplementaire::class);
    }
}
