<?php

declare(strict_types=1);

namespace App\Commande\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Dto\CreerCommandeDto;
use App\Commande\Dto\ProposerTarifDto;
use App\Commande\Enum\StatutCom;
use App\Commande\State\CommandeProvider;
use App\Commande\State\CreerCommandeProcessor;
use App\Commande\State\ProposerTarifProcessor;
use App\Prestation\Entity\Prestation;
use App\Prestation\Enum\TypeChampSupplementaire;
use App\Commande\Dto\AnnulationDto;
use App\Commande\Dto\ContreDemandeDto;
use App\Commande\Dto\DemandeExterneDto;
use App\Commande\Dto\LivraisonDto;
use App\Commande\State\CycleCommandeProcessor;
use App\Commande\State\DemandeExterneProcessor;
use App\Transaction\Dto\SessionPaiement;
use DateTimeImmutable;
use Symfony\Component\Clock\Clock;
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
            openapi: new Operation(
                summary: 'Consulter mon historique de commandes',
                description: 'Affiche mes achats par défaut. Un artiste peut consulter les commandes reçues ou uniquement celles dont le suivi est en cours.',
            ),
            order: ['dateDemande' => 'DESC', 'id' => 'DESC'],
            normalizationContext: ['groups' => ['commande:lire', 'commande:liste']],
            parameters: [
                'vue' => new QueryParameter(
                    schema: ['type' => 'string', 'enum' => ['achats', 'recues', 'recues_en_cours']],
                    description: 'Achats du compte, historique reçu ou demandes externes et commandes internes en cours reçues par l’artiste.',
                ),
            ],
            name: 'api_commandes_liste',
        ),
        new Get(
            uriTemplate: '/commandes/{id}',
            openapi: new Operation(
                summary: 'Suivre une commande',
                description: 'Le client qui a commandé et l’artiste concerné peuvent consulter la demande, son statut et les détails de son suivi.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            normalizationContext: ['groups' => ['commande:lire', 'commande:detail']],
            provider: CommandeProvider::class,
            name: 'api_commande_detail',
        ),
        new Post(
            uriTemplate: '/commandes',
            openapi: new Operation(
                summary: 'Commander une prestation',
                description: 'Le client connecté choisit une prestation, décrit sa demande et répond aux questions de l’artiste.',
            ),
            input: CreerCommandeDto::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: CreerCommandeProcessor::class,
            name: 'api_commande_creer',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/proposition',
            openapi: new Operation(
                summary: 'Proposer un tarif au client',
                description: 'L’artiste répond à une demande en indiquant son prix, un message et une date limite de réalisation.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: ProposerTarifDto::class,
            read: false,
            security: "is_granted('ROLE_ARTISTE')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: ProposerTarifProcessor::class,
            name: 'api_commande_proposition',
        ),
        new Post(
            uriTemplate: '/commandes/externes',
            openapi: new Operation(
                summary: 'Contacter un artiste sans compte',
                description: 'Le visiteur transmet sa demande et son email si l’artiste accepte les demandes externes et que la prestation dispose encore de places.',
            ),
            status: 201,
            input: DemandeExterneDto::class,
            read: false,
            security: "is_granted('PUBLIC_ACCESS')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: DemandeExterneProcessor::class,
            name: 'api_commande_externes',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/contre-demande',
            openapi: new Operation(
                summary: 'Demander une révision de la proposition',
                description: 'Le client explique ce qu’il souhaite modifier. La commande revient au statut `DEMANDE` pour permettre une nouvelle proposition.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: ContreDemandeDto::class,
            read: false,
            security: "is_granted('ROLE_USER')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_contre_demande',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/demarrer',
            openapi: new Operation(
                summary: 'Commencer la réalisation',
                description: 'L’artiste prend en charge une commande payée et en file d’attente. Elle passe au statut `EN_COURS`.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: false,
            read: false,
            security: "is_granted('ROLE_ARTISTE')",
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_demarrer',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/livrer',
            openapi: new Operation(
                summary: 'Remettre les livrables au client',
                description: 'L’artiste transmet les liens vers les fichiers réalisés. Le client peut ensuite valider la livraison.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: LivraisonDto::class,
            read: false,
            security: "is_granted('ROLE_ARTISTE')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_livrer',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/valider',
            openapi: new Operation(
                summary: 'Valider la livraison',
                description: 'Le client confirme la réception des livrables. La commande passe au statut `TERMINEE`.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: false,
            read: false,
            security: "is_granted('ROLE_USER')",
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_valider',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/annuler',
            openapi: new Operation(
                summary: 'Annuler avant paiement',
                description: 'Le client ou l’artiste annule une demande ou une proposition en indiquant le motif.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: AnnulationDto::class,
            read: false,
            security: "is_granted('ROLE_USER')",
            denormalizationContext: ['allow_extra_attributes' => false],
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_annuler',
        ),
        new Post(
            uriTemplate: '/commandes/{id}/paiement',
            openapi: new Operation(
                summary: 'Ouvrir la page de paiement',
                description: 'Le client reçoit le lien Stripe Checkout pour régler la proposition. Le paiement est confirmé après notification de Stripe.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            status: 200,
            input: false,
            read: false,
            security: "is_granted('ROLE_USER')",
            output: SessionPaiement::class,
            normalizationContext: [],
            processor: CycleCommandeProcessor::class,
            name: 'api_commande_paiement',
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
    private ?DateTimeImmutable $expireLe = null;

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

    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $reponsesObligatoires = null;

    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $reponsesFacultatives = null;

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
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $nomClientExterne = null,
    ) {
        if (trim($descriptionDemande ?? '') === '') {
            throw new InvalidArgumentException('Une demande requiert une description.');
        }
        if (!$estExterne && $client === null) {
            throw new InvalidArgumentException('Une demande interne requiert un client et une description.');
        }
        if ($estExterne && $client === null && !filter_var($emailClientExterne, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Une commande externe sans compte requiert un email de contact valide.');
        }
        if (!array_is_list($reference) || count(array_filter($reference, 'is_string')) !== count($reference)) {
            throw new InvalidArgumentException('Les références doivent former une liste de chaînes.');
        }

        $this->oeuvreFinale = new ArrayCollection();
        $this->reponsesObligatoires = $this->libellerReponses(obligatoires: true);
        $this->reponsesFacultatives = $this->libellerReponses(obligatoires: false);
        $this->messages = new ArrayCollection();
        $this->dateDemande = Clock::get()->now();
        $this->expireLe = $estExterne ? null : $this->dateDemande->modify('+7 days');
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

    #[Groups(['commande:liste'])]
    public function getTitrePrestation(): string
    {
        return $this->prestation->getTitre();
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

    #[Groups(['commande:lire'])]
    public function getEstExterne(): bool
    {
        return $this->estExterne();
    }

    public function estExterne(): bool
    {
        return $this->estExterne;
    }

    #[Groups(['commande:detail', 'commande:liste'])]
    public function getEmailClientExterne(): ?string
    {
        return $this->emailClientExterne;
    }

    #[Groups(['commande:detail', 'commande:liste'])]
    public function getNomClientExterne(): ?string
    {
        return $this->nomClientExterne;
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

    #[Groups(['commande:liste'])]
    public function getReponsesObligatoires(): array
    {
        // Les commandes antérieures à la migration contiennent uniquement les codes des réponses.
        return $this->reponsesObligatoires ?? $this->libellerReponses(obligatoires: true);
    }

    #[Groups(['commande:liste'])]
    public function getReponsesFacultatives(): array
    {
        return $this->reponsesFacultatives ?? $this->libellerReponses(obligatoires: false);
    }

    /** @return list<array{question: string, reponses: list<string>}> */
    private function libellerReponses(bool $obligatoires): array
    {
        if ($this->reponsesForm === []) {
            return [];
        }

        $resultat = [];
        foreach ($this->prestation->getChampsSupplementaires() as $champ) {
            $reponse = $this->reponsesForm[$champ->getId()] ?? null;
            if ($champ->estObligatoire() !== $obligatoires || $reponse === null || $reponse === [] || (is_string($reponse) && trim($reponse) === '')) {
                continue;
            }

            $valeurs = (array) $reponse;
            if ($champ->getType() !== TypeChampSupplementaire::TEXTE) {
                $libelles = array_column($champ->getOptions(), 'libelle', 'code');
                $valeurs = array_map(static fn (string $code): string => $libelles[$code] ?? $code, $valeurs);
            }
            $resultat[] = ['question' => $champ->getCategorie(), 'reponses' => $valeurs];
        }

        return $resultat;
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
        return $this->statutAu(Clock::get()->now());
    }

    public function statutAu(DateTimeImmutable $date): ?StatutCom
    {
        if (in_array($this->statut, [StatutCom::DEMANDE, StatutCom::PROPOSITION], true)
            && $this->expireLe !== null && $date >= $this->expireLe) {
            return StatutCom::EXPIREE;
        }
        // Un webhook peut être livré après l’expiration pour un paiement confirmé à temps.
        if ($this->statut === StatutCom::EXPIREE && $date < $this->expireLe) {
            return $this->prixPropose === null ? StatutCom::DEMANDE : StatutCom::PROPOSITION;
        }
        return $this->statut;
    }

    public function enregistrerExpiration(): void
    {
        $this->exigerStatut(StatutCom::EXPIREE);
        $this->statut = StatutCom::EXPIREE;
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

    #[Groups(['commande:detail'])]
    public function getDateLivraison(): ?DateTimeImmutable
    {
        return $this->dateLivraison;
    }

    #[Groups(['commande:detail'])]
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
        if ($this->getStatut() !== StatutCom::DEMANDE || $this->estExterne) {
            throw new \DomainException('Seule une demande interne en attente de proposition peut recevoir un tarif.');
        }

        $this->prixPropose = $prix;
        $this->messageProposition = $message;
        $this->dateLimite = $dateLimite;
        $this->statut = StatutCom::PROPOSITION;
        $this->expireLe = Clock::get()->now()->modify('+7 days');
    }

    public function contreDemander(): void
    {
        $this->exigerStatut(StatutCom::PROPOSITION);
        $this->statut = StatutCom::DEMANDE;
        $this->prixPropose = null;
        $this->dateLimite = null;
        $this->messageProposition = null;
        $this->expireLe = Clock::get()->now()->modify('+7 days');
    }

    public function confirmerPaiement(DateTimeImmutable $datePaiement): void
    {
        if ($this->statutAu($datePaiement) !== StatutCom::PROPOSITION) {
            throw new \DomainException('La proposition ne peut plus être payée.');
        }
        $this->statut = StatutCom::EN_FIL_ATTENTE;
    }

    public function demarrer(): void
    {
        $this->exigerStatut(StatutCom::EN_FIL_ATTENTE);
        $this->statut = StatutCom::EN_COURS;
    }

    public function livrer(): void
    {
        $this->exigerStatut(StatutCom::EN_COURS);
        if ($this->dateLivraison !== null) {
            throw new \DomainException('Cette commande a déjà été livrée.');
        }
        $this->dateLivraison = Clock::get()->now();
    }

    #[Groups(['commande:detail'])]
    public function getLivrables(): array
    {
        return array_map(static fn (Oeuvre $oeuvre): string => $oeuvre->getLienFichier(), $this->getOeuvreFinale());
    }

    public function valider(): void
    {
        $this->exigerStatut(StatutCom::EN_COURS);
        if ($this->dateLivraison === null) {
            throw new \DomainException('La commande doit être livrée avant sa validation.');
        }
        $this->dateValidation = Clock::get()->now();
        $this->statut = StatutCom::TERMINEE;
    }

    public function annulerAvantPaiement(Utilisateur $auteur, string $motif): void
    {
        if (!in_array($this->getStatut(), [StatutCom::DEMANDE, StatutCom::PROPOSITION], true)) {
            throw new \DomainException('Seule une demande ou une proposition en attente peut être annulée ici.');
        }
        $this->statut = StatutCom::ANNULEE;
        $this->annuleePar = $auteur;
        $this->motifAnnulation = $motif;
    }

    public function exigerStatut(StatutCom $statut): void
    {
        if ($this->getStatut() !== $statut) {
            throw new \DomainException('Le statut actuel ne permet pas cette action.');
        }
    }
}
