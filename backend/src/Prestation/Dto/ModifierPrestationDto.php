<?php

declare(strict_types=1);

namespace App\Prestation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ModifierPrestationDto
{
    // Sans valeur par défaut, un champ absent se distingue d'un champ envoyé à null.
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public string $titre;

    public bool $estActif;

    public ?string $description;

    public ?string $conditions;

    #[Assert\Length(max: 255)]
    public ?string $domaine;

    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Regex('/^\d{1,8}(?:\.\d{1,2})?$/D', message: 'Indiquez un montant positif ou nul avec au maximum deux décimales.')]
    public ?string $prixBase;

    /** @var list<string> */
    #[Assert\Type('list')]
    #[Assert\All([new Assert\NotBlank(), new Assert\Url(protocols: ['http', 'https'], requireTld: false)])]
    public array $liensImage;

    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $placesDisponible;

    /** @var list<ChampPrestationDto> */
    #[Assert\Type('list')]
    #[Assert\All([new Assert\NotNull(), new Assert\Type(ChampPrestationDto::class)])]
    #[Assert\Valid]
    public array $champsSupplementaires;

    public function champsFournis(): array
    {
        return array_intersect_key(get_object_vars($this), get_class_vars(self::class));
    }
}
