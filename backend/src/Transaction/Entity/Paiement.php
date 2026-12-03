<?php

declare(strict_types=1);

namespace App\Transaction\Entity;

use App\Commande\Entity\Commande;
use App\Transaction\Enum\StatutPaie;
use InvalidArgumentException;
use App\Transaction\Enum\StatutRemb;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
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

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $montantPaye = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $montantRembourse = '0.00';

    #[ORM\Column(enumType: StatutRemb::class, nullable: true)]
    private ?StatutRemb $statutRemboursement = null;

    #[ORM\Column(nullable: true)]
    private ?string $stripeIntentId = null;

    #[ORM\Column(nullable: true)]
    private ?string $stripeTransferId = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $datePaiement = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateTransfer = null;

    #[ORM\Column(nullable: true, unique: true)]
    private ?string $sessionCheckout = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $numeroTentative = 0;

    public function getSessionCheckout(): ?string
    {
        return $this->sessionCheckout;
    }

    public function ouvrirSession(string $id): void
    {
        $this->sessionCheckout = $id;
    }

    public function renouvelerTentative(): void
    {
        $this->sessionCheckout = null;
        ++$this->numeroTentative;
    }

    public function cleTentative(): string
    {
        return sprintf('zartist-paiement-%d-%d', $this->id, $this->numeroTentative);
    }

    public function confirmer(string $intent, string $montant, DateTimeImmutable $date): void
    {
        $this->stripeIntentId = $intent;
        $this->montantPaye = $montant;
        $this->datePaiement = $date;
        $this->statut = StatutPaie::NON_TRANSFERE;
    }

    public function enregistrerRemboursementTotal(): void
    {
        $this->montantRembourse = $this->montantPaye;
        $this->statutRemboursement = StatutRemb::EFFECTUE;
    }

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

    public function getMontantPaye(): string
    {
        return $this->montantPaye;
    }

    public function getMontantRembourse(): string
    {
        return $this->montantRembourse;
    }

    public function getStatutRemboursement(): ?StatutRemb
    {
        return $this->statutRemboursement;
    }

    public function getStripeIntentId(): ?string
    {
        return $this->stripeIntentId;
    }

    public function getStripeTransferId(): ?string
    {
        return $this->stripeTransferId;
    }

    public function getDatePaiement(): ?DateTimeImmutable
    {
        return $this->datePaiement;
    }

    public function getDateTransfer(): ?DateTimeImmutable
    {
        return $this->dateTransfer;
    }

    public function getStatut(): StatutPaie
    {
        return $this->statut;
    }
}
