<?php

declare(strict_types=1);

namespace App\Profil\Service;

use App\Authentification\Entity\Utilisateur;
use App\Profil\Entity\ProfilArtiste;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Point d'entrée du module Profil pour créer le profil artiste d'un utilisateur
 * (architecture §5.5 : la Modération appelle ce service lorsqu'une demande est acceptée).
 * N'enregistre pas en base : c'est l'appelant qui fait le flush().
 */
final class CreerProfilArtiste
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Crée le profil s'il n'existe pas encore. S'il existe déjà, il est renvoyé tel quel
     * (le modèle ne permet pas de changer le domaine d'un profil existant).
     */
    public function pourUtilisateur(Utilisateur $utilisateur, string $domaine): ProfilArtiste
    {
        $existant = $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $utilisateur]);
        if ($existant instanceof ProfilArtiste) {
            return $existant;
        }

        $profil = new ProfilArtiste($utilisateur, $domaine);
        $this->em->persist($profil);

        return $profil;
    }
}
