<?php

declare(strict_types=1);

namespace App\Prestation\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Oeuvre\Entity\Oeuvre;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Service
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class)]
    #[ORM\JoinTable(name: 'service_oeuvre_expo')]
    private Collection $oeuvreExpo;

    /** @var Collection<int, ChampSupplementaire> */
    #[ORM\OneToMany(mappedBy: 'service', targetEntity: ChampSupplementaire::class)]
    private Collection $champsSupplementaires;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $artiste,
        #[ORM\Column]
        private string $titre,
        #[ORM\Column]
        private bool $estActif,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null,
        #[ORM\Column(nullable: true)]
        private ?string $domaine = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $conditions = null,
        #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
        private ?string $prixBase = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $liensImage = [],
        #[ORM\Column(nullable: true)]
        private ?int $placesDisponible = null,
    ) {
        if ($estActif && (trim($description ?? '') === '' || trim($conditions ?? '') === '')) {
            throw new \InvalidArgumentException('Une prestation active requiert une description et des conditions.');
        }
        $this->oeuvreExpo = new ArrayCollection();
        $this->champsSupplementaires = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDomaine(): ?string
    {
        return $this->domaine;
    }

    public function getConditions(): ?string
    {
        return $this->conditions;
    }

    public function getPrixBase(): ?string
    {
        return $this->prixBase;
    }

    public function getLiensImage(): array
    {
        return $this->liensImage;
    }

    public function getPlacesDisponible(): ?int
    {
        return $this->placesDisponible;
    }

    /** @return list<Oeuvre> */
    public function getOeuvreExpo(): array
    {
        return $this->oeuvreExpo->getValues();
    }

    public function exposerOeuvre(Oeuvre $oeuvre): void
    {
        if (!$this->oeuvreExpo->contains($oeuvre)) {
            $this->oeuvreExpo->add($oeuvre);
        }
    }

    public function retirerOeuvreExposee(Oeuvre $oeuvre): void
    {
        $this->oeuvreExpo->removeElement($oeuvre);
    }

    /** @return list<ChampSupplementaire> */
    public function getChampsSupplementaires(): array
    {
        return $this->champsSupplementaires->getValues();
    }

    public function ajouterChampSupplementaire(ChampSupplementaire $champ): void
    {
        if ($champ->getService() !== $this) {
            throw new \InvalidArgumentException('Cette relation appartient à un autre objet.');
        }
        if (!$this->champsSupplementaires->contains($champ)) {
            $this->champsSupplementaires->add($champ);
        }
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
