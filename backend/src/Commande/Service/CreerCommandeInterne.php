<?php

declare(strict_types=1);

namespace App\Commande\Service;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Prestation\Entity\Prestation;
use App\Prestation\Service\PrixIndicatif;
use App\Prestation\Service\ValiderReponsesPrestation;
use App\Transaction\Service\CreerPaiementEnAttente;
use App\Notification\Service\NotifierCommande;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class CreerCommandeInterne
{
    public function __construct(
        private EntityManagerInterface $em,
        private ValiderReponsesPrestation $validerReponses,
        private NotifierCommande $notifier,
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
        return $this->em->wrapInTransaction(function () use ($prestation, $client, $description, $references, $reponses): Commande {
            // Relire sous verrou pour que deux demandes ne prennent pas la même place.
            $this->em->refresh($prestation, LockMode::PESSIMISTIC_WRITE);
            if (!$prestation->estActif()) {
                throw new \InvalidArgumentException('Cette prestation ne prend plus de demandes.');
            }
            if ($client->getId() === $prestation->getArtiste()->getId()) {
                throw new \InvalidArgumentException('Un artiste ne peut pas commander sa propre prestation.');
            }
            $supplements = $this->validerReponses->valider($prestation, $reponses);
            $prestation->reserverUnePlace();
            $commande = new Commande(
                prestation: $prestation,
                client: $client,
                descriptionDemande: $description,
                reference: $references,
                reponsesForm: $reponses,
                prixIndicatif: PrixIndicatif::calculer($prestation->getPrixBase(), $supplements),
            );
            $this->em->persist($commande);
            $this->creerPaiement->creer($commande);
            $this->em->flush();
            $this->notifier->envoyer($commande, $prestation->getArtiste(), 'Vous avez reçu une nouvelle demande.');

            return $commande;
        });
    }
}
