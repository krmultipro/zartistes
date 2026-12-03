<?php

declare(strict_types=1);

namespace App\Moderation\Repository;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Enum\StatutAcces;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes sur les demandes d'accès artiste.
 * Injecté directement comme service : l'entité n'a pas besoin de repositoryClass (modèle inchangé).
 *
 * @extends ServiceEntityRepository<DemandeAccesArtiste>
 */
class DemandeAccesArtisteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeAccesArtiste::class);
    }

    public function aUneDemandeEnAttente(Utilisateur $utilisateur): bool
    {
        return $this->count(['utilisateur' => $utilisateur, 'statut' => StatutAcces::EN_ATTENTE]) > 0;
    }

    /** @return list<DemandeAccesArtiste> les plus récentes d'abord */
    public function demandesDe(Utilisateur $utilisateur): array
    {
        return $this->findBy(['utilisateur' => $utilisateur], ['dateDemande' => 'DESC']);
    }
}
