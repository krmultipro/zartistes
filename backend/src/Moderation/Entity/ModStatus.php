<?php

declare(strict_types=1);

namespace App\Moderation\Entity;

use App\Authentification\Entity\Utilisateur;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ModStatus
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $utilisateur,
        #[ORM\Column]
        private string $type,
        #[ORM\Column(type: Types::TEXT)]
        private string $messageModeration,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $finSanction = null,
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

    public function getType(): string
    {
        return $this->type;
    }

    public function getMessageModeration(): string
    {
        return $this->messageModeration;
    }

    public function getFinSanction(): ?DateTimeImmutable
    {
        return $this->finSanction;
    }
}
