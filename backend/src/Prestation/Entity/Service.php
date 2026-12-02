<?php

declare(strict_types=1);

namespace App\Prestation\Entity;

use App\Authentification\Entity\Utilisateur;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Service
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $artiste,
        #[ORM\Column]
        private string $titre,
        #[ORM\Column]
        private bool $estActif,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getArtiste(): Utilisateur
    {
        return $this->artiste;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function estActif(): bool
    {
        return $this->estActif;
    }
}
