<?php

declare(strict_types=1);

namespace App\Avis\Entity;

use App\Commande\Entity\Commande;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Reviews
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Commande $commande,
        #[ORM\Column]
        private string $type,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        #[ORM\Column]
        private int $note,
        #[ORM\Column(type: Types::JSONB)]
        private array $tags = [],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): Commande
    {
        return $this->commande;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getNote(): int
    {
        return $this->note;
    }

    public function getTags(): array
    {
        return $this->tags;
    }
}
