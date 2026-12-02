<?php

declare(strict_types=1);

namespace App\Profil\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Oeuvre\Entity\Oeuvre;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ProfilArtiste
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class)]
    #[ORM\JoinTable(name: 'profil_artiste_portfolio')]
    private Collection $portfolio;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, unique: true)]
        private Utilisateur $utilisateur,
        #[ORM\Column]
        private string $domaine,
        #[ORM\Column]
        private bool $accepteCommandeExterne = false,
        #[ORM\Column(nullable: true)]
        private ?string $stripeAccountId = null,
    ) {
        $this->portfolio = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getDomaine(): string
    {
        return $this->domaine;
    }

    public function getAccepteCommandeExterne(): bool
    {
        return $this->accepteCommandeExterne;
    }

    public function getStripeAccountId(): ?string
    {
        return $this->stripeAccountId;
    }

    /** @return list<Oeuvre> */
    public function getPortfolio(): array
    {
        return $this->portfolio->getValues();
    }

    public function ajouterAuPortfolio(Oeuvre $oeuvre): void
    {
        if (!$this->portfolio->contains($oeuvre)) {
            $this->portfolio->add($oeuvre);
        }
    }

    public function retirerDuPortfolio(Oeuvre $oeuvre): void
    {
        $this->portfolio->removeElement($oeuvre);
    }
}
