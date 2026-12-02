<?php

declare(strict_types=1);

namespace App\Authentification\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données JSON attendues par POST /api/inscription.
 * Symfony remplit cet objet depuis le corps de la requête puis le valide.
 */
final class InscriptionDto
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public readonly string $email = '',

        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 4096)]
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
