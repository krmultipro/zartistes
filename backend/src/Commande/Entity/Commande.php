<?php

declare(strict_types=1);

namespace App\Commande\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Enum\StatutCom;
use App\Prestation\Entity\Service;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Commande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private DateTimeImmutable $dateDemande;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateLimite = null;

    #[ORM\Column(enumType: StatutCom::class, nullable: true)]
    private ?StatutCom $statut;

    /**
     * @param list<string> $reference
     * @param array<int, string|list<string>> $reponsesForm
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Service $service,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true)]
        private ?Utilisateur $client,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $descriptionDemande,
        #[ORM\Column]
        private bool $estExterne = false,
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $emailClientExterne = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $reference = [],
        #[ORM\Column(type: Types::JSONB)]
        private array $reponsesForm = [],
    ) {
        if (!$estExterne && ($client === null || trim($descriptionDemande ?? '') === '')) {
            throw new InvalidArgumentException('Une demande interne requiert un client et une description.');
        }
        if (!array_is_list($reference) || count(array_filter($reference, 'is_string')) !== count($reference)) {
            throw new InvalidArgumentException('Les références doivent former une liste de chaînes.');
        }

        $this->dateDemande = new DateTimeImmutable();
        $this->statut = $estExterne ? null : StatutCom::DEMANDE;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function getClient(): ?Utilisateur
    {
        return $this->client;
    }

    public function getDescriptionDemande(): ?string
    {
        return $this->descriptionDemande;
    }

    public function estExterne(): bool
    {
        return $this->estExterne;
    }

    public function getEmailClientExterne(): ?string
    {
        return $this->emailClientExterne;
    }

    public function getReference(): array
    {
        return $this->reference;
    }

    public function getReponsesForm(): array
    {
        return $this->reponsesForm;
    }

    public function getDateDemande(): DateTimeImmutable
    {
        return $this->dateDemande;
    }

    public function getDateLimite(): ?DateTimeImmutable
    {
        return $this->dateLimite;
    }

    public function getStatut(): ?StatutCom
    {
        return $this->statut;
    }

    public function fixerDateLimite(DateTimeImmutable $dateLimite): void
    {
        $this->dateLimite = $dateLimite;
    }
}
