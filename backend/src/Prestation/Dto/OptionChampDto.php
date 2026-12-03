<?php

declare(strict_types=1);

namespace App\Prestation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class OptionChampDto
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        public string $code = '',
        #[Assert\NotBlank(normalizer: 'trim')]
        public string $libelle = '',
    ) {
    }
}
