<?php

declare(strict_types=1);

namespace App\Moderation\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Moderation\Enum\StatutSign;
use App\Oeuvre\Entity\Oeuvre;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Signalement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(
        nullable: true,
        columnDefinition: 'INTEGER DEFAULT NULL CONSTRAINT signalement_une_cible CHECK (num_nonnulls(commande_id, oeuvre_id, utilisateur_cible_id) = 1)',
    )]
    private ?Commande $commande = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Oeuvre $oeuvre = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Utilisateur $utilisateurCible = null;

    #[ORM\Column(enumType: StatutSign::class)]
    private StatutSign $statut = StatutSign::OUVERT;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decision = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateResolution = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'signalements')]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $auteur,
        Commande|Oeuvre|Utilisateur $cible,
        #[ORM\Column]
        private string $type,
        #[ORM\Column(type: Types::TEXT)]
        private string $motif,
        #[ORM\Column(type: Types::TEXT)]
        private string $description,
        #[ORM\Column]
        private DateTimeImmutable $dateCreation = new DateTimeImmutable(),
    ) {
        match (true) {
            $cible instanceof Commande => $this->commande = $cible,
            $cible instanceof Oeuvre => $this->oeuvre = $cible,
            $cible instanceof Utilisateur => $this->utilisateurCible = $cible,
        };
        $auteur->ajouterSignalement($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuteur(): Utilisateur
    {
        return $this->auteur;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getDateCreation(): DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getCible(): Commande|Oeuvre|Utilisateur
    {
        return $this->commande ?? $this->oeuvre ?? $this->utilisateurCible;
    }

    public function getStatut(): StatutSign
    {
        return $this->statut;
    }

    public function getDecision(): ?string
    {
        return $this->decision;
    }

    public function getDateResolution(): ?DateTimeImmutable
    {
        return $this->dateResolution;
    }
}
