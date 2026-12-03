<?php

declare(strict_types=1);

namespace App\Moderation\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BackedEnumFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use App\Authentification\Entity\Utilisateur;
use App\Moderation\Dto\DemandeAccesDto;
use App\Moderation\Dto\TraitementDemandeDto;
use App\Moderation\Enum\StatutAcces;
use App\Moderation\State\CreerDemandeAccesProcessor;
use App\Moderation\State\MesDemandesAccesProvider;
use App\Moderation\State\TraiterDemandeAccesProcessor;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/*
 * API Platform — demandes d'accès au rôle artiste (CDC §4, RM04, RM10).
 * Les attributs ci-dessous et les méthodes accepter()/refuser() ne changent AUCUNE colonne :
 * le modèle de données est identique.
 *
 * Groupe de lecture : demande:lire. Pour l'admin, l'utilisateur demandeur est inclus
 * (groupes utilisateur:lire + utilisateur:prive de l'entité Utilisateur).
 */
#[ApiResource(
    shortName: 'DemandeAccesArtiste',
    operations: [
        // Un utilisateur connecté demande le rôle artiste.
        new Post(
            uriTemplate: '/demandes-acces',
            normalizationContext: ['groups' => ['demande:lire']],
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: DemandeAccesDto::class,
            processor: CreerDemandeAccesProcessor::class,
            name: 'api_demande_acces_creer',
        ),
        // L'utilisateur consulte ses propres demandes (statut, message de l'admin).
        new GetCollection(
            uriTemplate: '/moi/demandes-acces',
            paginationEnabled: false,
            normalizationContext: ['groups' => ['demande:lire']],
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            provider: MesDemandesAccesProvider::class,
            name: 'api_demande_acces_miennes',
        ),
        // Admin : toutes les demandes, les plus anciennes d'abord. Filtre : ?statut=EN_ATTENTE
        new GetCollection(
            uriTemplate: '/demandes-acces',
            order: ['dateDemande' => 'ASC'],
            normalizationContext: ['groups' => ['demande:lire', 'utilisateur:lire', 'utilisateur:prive']],
            security: "is_granted('ROLE_ADMIN')",
            name: 'api_demande_acces_liste',
        ),
        // Admin ou auteur de la demande : détail d'une demande.
        new Get(
            uriTemplate: '/demandes-acces/{id}',
            normalizationContext: ['groups' => ['demande:lire', 'utilisateur:lire', 'utilisateur:prive']],
            security: "is_granted('ROLE_ADMIN') or object.getUtilisateur() == user",
            name: 'api_demande_acces_detail',
        ),
        // Admin : accepte (avec un domaine) ou refuse, avec un message.
        // read: false → le processor charge lui-même la demande (404 si elle n'existe pas).
        new Post(
            uriTemplate: '/demandes-acces/{id}/traitement',
            uriVariables: ['id' => new Link(fromClass: DemandeAccesArtiste::class)],
            status: 200,
            normalizationContext: ['groups' => ['demande:lire', 'utilisateur:lire', 'utilisateur:prive']],
            security: "is_granted('ROLE_ADMIN')",
            input: TraitementDemandeDto::class,
            read: false,
            processor: TraiterDemandeAccesProcessor::class,
            name: 'api_demande_acces_traiter',
        ),
    ],
)]
#[ApiFilter(BackedEnumFilter::class, properties: ['statut'])]
#[ORM\Entity]
class DemandeAccesArtiste
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['demande:lire'])]
    private ?int $id = null;

    #[ORM\Column(enumType: StatutAcces::class)]
    #[Groups(['demande:lire'])]
    private StatutAcces $statut = StatutAcces::EN_ATTENTE;

    // Décision prise : la colonne motifRefus contient le message de l'admin, que la demande
    // soit acceptée OU refusée. Exposée sous le nom « messageAdmin » dans l'API pour rester clair.
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['demande:lire'])]
    #[SerializedName('messageAdmin')]
    private ?string $motifRefus = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['demande:lire'])]
    private ?DateTimeImmutable $dateTraitement = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        #[Groups(['demande:lire'])]
        private Utilisateur $utilisateur,
        #[ORM\Column(type: Types::TEXT)]
        #[Groups(['demande:lire'])]
        private string $message,
        #[ORM\Column(type: Types::TEXT)]
        #[Groups(['demande:lire'])]
        private string $portfolio,
        #[ORM\Column(length: 14, nullable: true)]
        #[Groups(['demande:lire'])]
        private ?string $siret = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        #[Groups(['demande:lire'])]
        private ?string $justificatif = null,
        #[ORM\Column]
        #[Groups(['demande:lire'])]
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

    // ---- Traitement par un administrateur (ajouté : aucune colonne modifiée) ----

    public function estEnAttente(): bool
    {
        return $this->statut === StatutAcces::EN_ATTENTE;
    }

    /** Le message de l'admin est stocké dans motifRefus (voir le commentaire sur la propriété). */
    public function accepter(string $messageAdmin): void
    {
        $this->traiter(StatutAcces::ACCEPTEE, $messageAdmin);
    }

    public function refuser(string $motif): void
    {
        $this->traiter(StatutAcces::REFUSEE, $motif);
    }

    private function traiter(StatutAcces $decision, string $message): void
    {
        if (!$this->estEnAttente()) {
            throw new \LogicException('Cette demande a déjà été traitée.');
        }
        $this->statut = $decision;
        $this->motifRefus = $message;
        $this->dateTraitement = new DateTimeImmutable();
    }
}
