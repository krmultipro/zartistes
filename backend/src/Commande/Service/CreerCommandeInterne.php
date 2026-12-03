<?php

declare(strict_types=1);

namespace App\Commande\Service;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Prestation\Entity\Prestation;
use App\Prestation\Service\ValiderReponsesPrestation;
use App\Transaction\Service\CreerPaiementEnAttente;
use Doctrine\ORM\EntityManagerInterface;

final class CreerCommandeInterne
{
    public function __construct(
        private EntityManagerInterface $em,
        private ValiderReponsesPrestation $validerReponses,
        private CreerPaiementEnAttente $creerPaiement,
    ) {
    }

    /**
     * @param list<string> $references
     * @param array<int, string|list<string>> $reponses
     */
    public function creer(
        Prestation $prestation,
        Utilisateur $client,
        string $description,
        array $references = [],
        array $reponses = [],
    ): Commande {
        $this->validerReponses->valider($prestation, $reponses);

        $commande = new Commande(
            prestation: $prestation,
            client: $client,
            descriptionDemande: $description,
            reference: $references,
            reponsesForm: $reponses,
        );

        $this->em->wrapInTransaction(function () use ($commande): void {
            $this->em->persist($commande);
            $this->creerPaiement->creer($commande);
        });

        return $commande;
    }
}
