<?php

declare(strict_types=1);

namespace App\Commande\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LivraisonDto
{
    public function __construct(
        #[Assert\Type('list')]
        #[Assert\Count(min: 1)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Url(protocols: ['https', 'http'], requireTld: true)])]
        public array $livrables = [],
    ) {
    }
}
