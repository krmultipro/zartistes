<?php

declare(strict_types=1);

namespace App\Commande\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Dto\CreerCommandeDto;
use App\Commande\Dto\ProposerTarifDto;
use App\Commande\Enum\StatutCom;
use App\Commande\State\CommandeProvider;
use App\Commande\State\CreerCommandeProcessor;
use App\Commande\State\ProposerTarifProcessor;
use App\Prestation\Entity\Prestation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use App\Messagerie\Entity\Message;
use App\Oeuvre\Entity\Oeuvre;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/commandes',
            order: ['dateDemande' => 'DESC', 'id' => 'DESC'],
            parameters: [
                'vue' => new QueryParameter(
                    schema: ['type' => 'string', 'enum' => ['achats', 'recues']],
                    description: 'Achats du compte (par défaut) ou commandes reçues pour ses prestations.',
                ),
            ],
            name: 'api_commandes_liste',
        ),
        new Get(
            uriTemplate: '/commandes/{id}',
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            provider: CommandeProvider::class,
            name: 'api_commande_detail',
        ),
        new Post(
            uriTemplate: '/commandes',
            input: CreerCommandeDto::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: CreerCommandeProcessor::class,
            name: 'api_commande_creer',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/proposition',
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: ProposerTarifDto::class,
            read: false,
            security: "is_granted('ROLE_ARTISTE')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: ProposerTarifProcessor::class,
            name: 'api_commande_proposition',
        ),
    ],
    normalizationContext: ['groups' => ['commande:lire']],
    security: "is_granted('ROLE_USER')",
)]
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

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $prixPropose = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $messageProposition = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateLivraison = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateValidation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Utilisateur $annuleePar = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifAnnulation = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\OneToMany(mappedBy: 'commande', targetEntity: Oeuvre::class)]
    private Collection $oeuvreFinale;

    /** @var Collection<int, Message> */
    #[ORM\OneToMany(mappedBy: 'commande', targetEntity: Message::class)]
    private Collection $messages;

    /**
     * @param list<string> $reference
     * @param array<int, string|list<string>> $reponsesForm
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'service_id', nullable: false)]
        private Prestation $prestation,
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
        #[ORM\Column(type: Types::DECIMAL, precision: 16, scale: 2, nullable: true)]
        private ?string $prixIndicatif = null,
    ) {
        if (!$estExterne && ($client === null || trim($descriptionDemande ?? '') === '')) {
            throw new InvalidArgumentException('Une demande interne requiert un client et une description.');
        }
        if ($estExterne && $client === null && !filter_var($emailClientExterne, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Une commande externe sans compte requiert un email de contact valide.');
        }
        if (!array_is_list($reference) || count(array_filter($reference, 'is_string')) !== count($reference)) {
            throw new InvalidArgumentException('Les références doivent former une liste de chaînes.');
        }

        $this->oeuvreFinale = new ArrayCollection();
        $this->messages = new ArrayCollection();
        $this->dateDemande = new DateTimeImmutable();
        $this->statut = $estExterne ? null : StatutCom::DEMANDE;
    }

    #[Groups(['commande:lire'])]
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPrestation(): Prestation
    {
        return $this->prestation;
    }

    public function getClient(): ?Utilisateur
    {
        return $this->client;
    }

    #[Groups(['commande:lire'])]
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

    #[Groups(['commande:lire'])]
    public function getReference(): array
    {
        return $this->reference;
    }

    #[Groups(['commande:lire'])]
    public function getReponsesForm(): array
    {
        return $this->reponsesForm;
    }

    #[Groups(['commande:lire'])]
    public function getDateDemande(): DateTimeImmutable
    {
        return $this->dateDemande;
    }

    #[Groups(['commande:lire'])]
    public function getDateLimite(): ?DateTimeImmutable
    {
        return $this->dateLimite;
    }

    #[Groups(['commande:lire'])]
    public function getStatut(): ?StatutCom
    {
        return $this->statut;
    }

    #[Groups(['commande:lire'])]
    public function getPrixIndicatif(): ?string
    {
        return $this->prixIndicatif;
    }

    #[Groups(['commande:lire'])]
    public function getPrixPropose(): ?string
    {
        return $this->prixPropose;
    }

    #[Groups(['commande:lire'])]
    public function getMessageProposition(): ?string
    {
        return $this->messageProposition;
    }

    public function getDateLivraison(): ?DateTimeImmutable
    {
        return $this->dateLivraison;
    }

    public function getDateValidation(): ?DateTimeImmutable
    {
        return $this->dateValidation;
    }

    public function getAnnuleePar(): ?Utilisateur
    {
        return $this->annuleePar;
    }

    public function getMotifAnnulation(): ?string
    {
        return $this->motifAnnulation;
    }

    /** @return list<Oeuvre> */
    public function getOeuvreFinale(): array
    {
        return $this->oeuvreFinale->getValues();
    }

    public function ajouterOeuvreFinale(Oeuvre $oeuvre): void
    {
        if ($oeuvre->getCommande() !== $this) {
            throw new \InvalidArgumentException('Cette relation appartient à un autre objet.');
        }
        if (!$this->oeuvreFinale->contains($oeuvre)) {
            $this->oeuvreFinale->add($oeuvre);
        }
    }

    /** @return list<Message> */
    public function getMessages(): array
    {
        return $this->messages->getValues();
    }

    public function ajouterMessage(Message $message): void
    {
        if ($message->getCommande() !== $this) {
            throw new \InvalidArgumentException('Cette relation appartient à un autre objet.');
        }
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
        }
    }

    public function fixerDateLimite(DateTimeImmutable $dateLimite): void
    {
        $this->dateLimite = $dateLimite;
    }

    public function proposerTarif(string $prix, string $message, DateTimeImmutable $dateLimite): void
    {
        if ($this->statut !== StatutCom::DEMANDE || $this->estExterne) {
            throw new \DomainException('Seule une demande interne en attente de proposition peut recevoir un tarif.');
        }

        $this->prixPropose = $prix;
        $this->messageProposition = $message;
        $this->dateLimite = $dateLimite;
        $this->statut = StatutCom::PROPOSITION;
    }
}
