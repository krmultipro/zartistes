<?php

declare(strict_types=1);

namespace App\Authentification\Dto;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données attendues par POST /api/moi/suppression : confirmation par le mot de passe.
 * Action irréversible : un jeton volé ne suffit pas pour supprimer le compte.
 */
final class SuppressionCompteDto
{
    public function __construct(
        #[Assert\NotBlank]
        #[UserPassword(message: 'Le mot de passe est incorrect.')]
        public readonly string $motDePasse = '',
    ) {
    }
}
