<?php

declare(strict_types=1);

namespace App\Moderation\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Enum\StatutAcces;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class DemandeAccesArtiste
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: StatutAcces::class)]
    private StatutAcces $statut = StatutAcces::EN_ATTENTE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifRefus = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateTraitement = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        #[ORM\Column(type: Types::TEXT)]
        private string $portfolio,
        #[ORM\Column(length: 14, nullable: true)]
        private ?string $siret = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $justificatif = null,
        #[ORM\Column]
        private DateTimeImmutable $dateDemande = new DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getPortfolio(): string
    {
        return $this->portfolio;
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    public function getJustificatif(): ?string
    {
        return $this->justificatif;
    }

    public function getDateDemande(): DateTimeImmutable
    {
        return $this->dateDemande;
    }

    public function getStatut(): StatutAcces
    {
        return $this->statut;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function getDateTraitement(): ?DateTimeImmutable
    {
        return $this->dateTraitement;
    }
}
