<?php

declare(strict_types=1);

namespace App\Commande\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AnnulationDto
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        public string $motifAnnulation = '',
    ) {
    }
}
