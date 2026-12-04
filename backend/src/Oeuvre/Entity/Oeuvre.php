<?php

declare(strict_types=1);

namespace App\Oeuvre\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Oeuvre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, Utilisateur> */
    #[ORM\ManyToMany(targetEntity: Utilisateur::class, mappedBy: 'favoris', fetch: 'EXTRA_LAZY')]
    private Collection $utilisateursFavoris;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $artiste,
        #[ORM\Column(type: Types::TEXT)]
        private string $lienFichier,
        #[ORM\Column]
        private string $typeFichier,
        #[ORM\Column]
        private string $titre,
        #[ORM\Column(type: Types::TEXT)]
        private string $description,
        #[ORM\Column]
        private string $domaine,
        #[ORM\Column(type: Types::JSONB)]
        private array $motsCles = [],
        #[ORM\ManyToOne(inversedBy: 'oeuvreFinale')]
        #[ORM\JoinColumn(nullable: true)]
        private ?Commande $commande = null,
        #[ORM\Column]
        private DateTimeImmutable $date = new DateTimeImmutable(),
    ) {
        $this->utilisateursFavoris = new ArrayCollection();
        $commande?->ajouterOeuvreFinale($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getArtiste(): Utilisateur
    {
        return $this->artiste;
    }

    public function getLienFichier(): string
    {
        return $this->lienFichier;
    }

    public function getTypeFichier(): string
    {
        return $this->typeFichier;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getDomaine(): string
    {
        return $this->domaine;
    }

    public function getMotsCles(): array
    {
        return $this->motsCles;
    }

    public function getCommande(): ?Commande
    {
        return $this->commande;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getNbFavoris(): int
    {
        return $this->utilisateursFavoris->count();
    }

    public function ajouterAuxFavorisDe(Utilisateur $utilisateur): void
    {
        if (!$this->utilisateursFavoris->contains($utilisateur)) {
            $this->utilisateursFavoris->add($utilisateur);
            $utilisateur->ajouterFavori($this);
        }
    }

    public function retirerDesFavorisDe(Utilisateur $utilisateur): void
    {
        if ($this->utilisateursFavoris->removeElement($utilisateur)) {
            $utilisateur->retirerFavori($this);
        }
    }
}
