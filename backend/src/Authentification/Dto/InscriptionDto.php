<?php

declare(strict_types=1);

namespace App\Authentification\Dto;

use App\Authentification\Entity\Utilisateur;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données JSON attendues par POST /api/inscription (entrée de l'opération API Platform).
 * API Platform remplit cet objet depuis le corps de la requête, le valide,
 * puis le transmet à InscriptionProcessor.
 */
#[UniqueEntity(fields: ['email'], entityClass: Utilisateur::class, message: 'Cet email est déjà utilisé.')]
#[UniqueEntity(fields: ['identifiant'], entityClass: Utilisateur::class, message: 'Cet identifiant est déjà pris.')]
final class InscriptionDto
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public readonly string $email = '',

        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 4096)]
        // Robustesse estimée par Symfony (entropie ≥ 80 bits = niveau « moyen », minimum recommandé par la CNIL).
        #[Assert\PasswordStrength(message: 'Mot de passe trop faible : allongez-le et mélangez minuscules, majuscules, chiffres et symboles.')]
        public readonly string $motDePasse = '',

        // RM02 : identifiant unique, utilisé dans les URL de profil.
        #[Assert\NotBlank]
        #[Assert\Length(min: 3, max: 50)]
        #[Assert\Regex(pattern: '/^[a-zA-Z0-9_.-]+$/', message: 'Lettres, chiffres, « _ », « . » et « - » uniquement.')]
        public readonly string $identifiant = '',

        // RM03 : pseudo optionnel, les doublons sont autorisés.
        #[Assert\Length(max: 50)]
        public readonly ?string $pseudo = null,
    ) {
    }
}
