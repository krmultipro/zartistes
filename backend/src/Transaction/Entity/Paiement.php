<?php

declare(strict_types=1);

namespace App\Transaction\Entity;

use App\Commande\Entity\Commande;
use App\Transaction\Enum\StatutPaie;
use InvalidArgumentException;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Paiement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: StatutPaie::class)]
    private StatutPaie $statut = StatutPaie::EN_ATTENTE;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Commande $commande,
    ) {
        if ($commande->estExterne()) {
            throw new InvalidArgumentException('Une commande externe est suivie sans paiement sur Zartist.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): Commande
    {
        return $this->commande;
    }

    public function getStatut(): StatutPaie
    {
        return $this->statut;
    }
}
