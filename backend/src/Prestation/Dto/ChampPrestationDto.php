<?php

declare(strict_types=1);

namespace App\Prestation\Dto;

use App\Prestation\Enum\TypeChampSupplementaire;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChampPrestationDto
{
    /** @param list<OptionChampDto> $options */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $categorie = '',

        #[Assert\NotNull]
        public ?TypeChampSupplementaire $type = null,

        public bool $estObligatoire = false,
        public ?string $description = null,

        #[Assert\Type('list')]
        #[Assert\All([new Assert\NotNull(), new Assert\Type(OptionChampDto::class)])]
        #[Assert\Valid]
        #[Assert\When(expression: 'this.type != null and this.type.value != "texte"', constraints: [new Assert\Count(min: 1)])]
        public array $options = [],

        #[Assert\NotBlank]
        #[Assert\Regex('/^\d{1,8}(?:\.\d{1,2})?$/D', message: 'Indiquez un supplément positif ou nul avec au maximum deux décimales.')]
        public string $prixSupplementaire = '0.00',

        #[Assert\Positive]
        public ?int $id = null,
    ) {
    }
}
