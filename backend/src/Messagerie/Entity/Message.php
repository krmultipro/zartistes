<?php

declare(strict_types=1);

namespace App\Messagerie\Entity;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Message
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $auteur,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $destinataire,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        #[ORM\ManyToOne(inversedBy: 'messages')]
        #[ORM\JoinColumn(nullable: true)]
        private ?Commande $commande = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $pieceJointe = null,
        #[ORM\Column]
        private DateTimeImmutable $date = new DateTimeImmutable(),
    ) {
        $commande?->ajouterMessage($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): ?Commande
    {
        return $this->commande;
    }

    public function getAuteur(): Utilisateur
    {
        return $this->auteur;
    }

    public function getDestinataire(): Utilisateur
    {
        return $this->destinataire;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getPieceJointe(): ?string
    {
        return $this->pieceJointe;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }
}
