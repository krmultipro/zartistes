<?php

declare(strict_types=1);

namespace App\Commande\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreerCommandeDto
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 2147483647)]
        public ?int $prestationId = null,

        #[Assert\NotBlank(normalizer: 'trim')]
        public string $descriptionDemande = '',

        #[Assert\Type('list')]
        #[Assert\All([new Assert\NotNull(), new Assert\Type('string')])]
        public array $reference = [],

        public array $reponsesForm = [],

        // Un montant affiché par le client peut être transmis mais seul le calcul serveur est enregistré.
        public mixed $prixIndicatif = null,
    ) {
    }
}
