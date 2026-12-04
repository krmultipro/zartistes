<?php

declare(strict_types=1);

namespace App\Authentification\Dto;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données attendues par POST /api/moi/mot-de-passe.
 *
 * L'ancien mot de passe est exigé : quelqu'un qui aurait volé le jeton JWT (ex. ordinateur
 * resté connecté) ne peut pas prendre le contrôle du compte en changeant le mot de passe.
 */
final class ChangementMotDePasseDto
{
    public function __construct(
        // UserPassword (fourni par Symfony) compare la valeur au hash du compte connecté.
        #[Assert\NotBlank]
        #[UserPassword(message: 'Le mot de passe actuel est incorrect.')]
        public readonly string $ancienMotDePasse = '',

        // Mêmes règles qu'à l'inscription (voir InscriptionDto).
        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 4096)]
        #[Assert\PasswordStrength(message: 'Mot de passe trop faible : allongez-le et mélangez minuscules, majuscules, chiffres et symboles.')]
        #[Assert\NotIdenticalTo(propertyPath: 'ancienMotDePasse', message: 'Le nouveau mot de passe doit être différent de l\'actuel.')]
        public readonly string $nouveauMotDePasse = '',
    ) {
    }
}
