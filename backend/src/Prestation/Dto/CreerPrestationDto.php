<?php

declare(strict_types=1);

namespace App\Prestation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreerPrestationDto
{
    /**
     * @param list<string> $liensImage
     * @param list<ChampPrestationDto> $champsSupplementaires
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $titre = '',

        public bool $estActif = true,

        #[Assert\When(expression: 'this.estActif', constraints: [new Assert\NotBlank(normalizer: 'trim')])]
        public ?string $description = null,

        #[Assert\When(expression: 'this.estActif', constraints: [new Assert\NotBlank(normalizer: 'trim')])]
        public ?string $conditions = null,

        #[Assert\Length(max: 255)]
        public ?string $domaine = null,

        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Regex('/^\d{1,8}(?:\.\d{1,2})?$/D', message: 'Indiquez un montant positif ou nul avec au maximum deux décimales.')]
        public ?string $prixBase = null,

        #[Assert\Type('list')]
        #[Assert\All([new Assert\NotBlank(), new Assert\Url(protocols: ['http', 'https'], requireTld: false)])]
        public array $liensImage = [],

        #[Assert\Range(min: 0, max: 2147483647)]
        public ?int $placesDisponible = null,

        #[Assert\Type('list')]
        #[Assert\All([new Assert\NotNull(), new Assert\Type(ChampPrestationDto::class)])]
        #[Assert\Valid]
        public array $champsSupplementaires = [],
    ) {
    }
}
