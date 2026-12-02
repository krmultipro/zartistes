<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeChampSupplementaire;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ChampSupplementaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param list<array{code: string, libelle: string}> $options */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Service $service,
        #[ORM\Column]
        private string $categorie,
        #[ORM\Column(enumType: TypeChampSupplementaire::class)]
        private TypeChampSupplementaire $type,
        #[ORM\Column]
        private bool $estObligatoire = false,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $options = [],
        #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
        private string $prixSupplementaire = '0.00',
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function getCategorie(): string
    {
        return $this->categorie;
    }

    public function getType(): TypeChampSupplementaire
    {
        return $this->type;
    }

    public function estObligatoire(): bool
    {
        return $this->estObligatoire;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getPrixSupplementaire(): string
    {
        return $this->prixSupplementaire;
    }

    /** @param list<array{code: string, libelle: string}> $options */
    public function configurer(string $categorie, ?string $description, TypeChampSupplementaire $type, bool $estObligatoire, array $options): void
    {
        $this->categorie = $categorie;
        $this->description = $description;
        $this->type = $type;
        $this->estObligatoire = $estObligatoire;
        $this->options = $options;
    }
}
