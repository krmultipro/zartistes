<?php

declare(strict_types=1);

namespace App\Transaction\Service;

use App\Commande\Entity\Commande;
use App\Transaction\Entity\Paiement;
use Doctrine\ORM\EntityManagerInterface;

final class CreerPaiementEnAttente
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function creer(Commande $commande): void
    {
        $this->em->persist(new Paiement($commande));
    }
}
