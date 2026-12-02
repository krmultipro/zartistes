<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ChampSupplementaire;
use App\Entity\Commande;
use App\Entity\Paiement;
use App\Entity\Service;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final class CreerCommandeInterne
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @param list<string> $references
     * @param array<int, string|list<string>> $reponses
     */
    public function creer(
        Service $service,
        Utilisateur $client,
        string $description,
        array $references = [],
        array $reponses = [],
    ): Commande {
        $this->verifierReponses($service, $reponses);

        $commande = new Commande(
            service: $service,
            client: $client,
            descriptionDemande: $description,
            reference: $references,
            reponsesForm: $reponses,
        );

        $this->em->wrapInTransaction(function () use ($commande): void {
            $this->em->persist($commande);
            $this->em->persist(new Paiement($commande));
        });

        return $commande;
    }

    private function verifierReponses(Service $service, array $reponses): void
    {
        $champs = $this->em->getRepository(ChampSupplementaire::class)->findBy(['service' => $service]);
        foreach ($champs as $champ) {
            $id = $champ->getId();
            if (array_key_exists($id, $reponses)) {
                $champ->verifierReponse($reponses[$id]);
                unset($reponses[$id]);
            } elseif ($champ->estObligatoire()) {
                throw new InvalidArgumentException("Le champ « {$champ->getCategorie()} » est obligatoire.");
            }
        }

        if ($reponses !== []) {
            throw new InvalidArgumentException('Un champ envoyé est inconnu pour ce service.');
        }
    }
}
