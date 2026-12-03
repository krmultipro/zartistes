<?php

declare(strict_types=1);

namespace App\Commande\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ProposerTarifDto
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^\d{1,8}(?:\.\d{1,2})?$/D')]
        public string $prixPropose = '',

        #[Assert\NotBlank(normalizer: 'trim')]
        public string $messageProposition = '',

        #[Assert\NotBlank]
        #[Assert\Date]
        public string $dateLimite = '',
    ) {
    }
}
