<?php

declare(strict_types=1);

namespace App\Prestation\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Oeuvre\Entity\Oeuvre;
use App\Prestation\Dto\CreerPrestationDto;
use App\Prestation\Dto\ModifierPrestationDto;
use App\Prestation\State\CreerPrestationProcessor;
use App\Prestation\State\ModifierPrestationProcessor;
use App\Prestation\State\ModifierPrestationProvider;
use App\Prestation\State\PrestationProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/prestations/{id}',
            openapi: new Operation(
                summary: 'Voir la fiche d’une prestation',
                description: 'Tout visiteur peut consulter une prestation active, ses places disponibles et son formulaire de commande.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            normalizationContext: ['groups' => ['prestation:lire'], 'skip_null_values' => false],
            provider: PrestationProvider::class,
            name: 'api_prestation_detail',
        ),
        new GetCollection(
            uriTemplate: '/prestations',
            openapi: new Operation(
                summary: 'Explorer les prestations actives',
                description: 'Catalogue public des prestations, des plus récentes aux plus anciennes.',
            ),
            order: ['id' => 'DESC'],
            normalizationContext: ['groups' => ['prestation:catalogue'], 'skip_null_values' => false],
            name: 'api_prestations_catalogue',
        ),
        new Post(
            uriTemplate: '/prestations',
            openapi: new Operation(
                summary: 'Créer une prestation',
                description: 'L’artiste définit son offre, ses conditions, son prix de base et les questions à poser au client.',
            ),
            normalizationContext: ['groups' => ['prestation:lire'], 'skip_null_values' => false],
            denormalizationContext: ['allow_extra_attributes' => false],
            security: "is_granted('ROLE_ARTISTE')",
            input: CreerPrestationDto::class,
            processor: CreerPrestationProcessor::class,
            name: 'api_prestation_creer',
        ),
        new Patch(
            uriTemplate: '/prestations/{id}',
            openapi: new Operation(
                summary: 'Modifier ma prestation',
                description: 'L’artiste propriétaire peut ajuster son offre, modifier le formulaire ou désactiver la prestation.',
            ),
            requirements: ['id' => '[1-9][0-9]{0,9}'],
            inputFormats: ['json' => ['application/merge-patch+json']],
            normalizationContext: ['groups' => ['prestation:lire'], 'skip_null_values' => false],
            denormalizationContext: ['allow_extra_attributes' => false],
            security: "is_granted('ROLE_ARTISTE')",
            input: ModifierPrestationDto::class,
            provider: ModifierPrestationProvider::class,
            processor: ModifierPrestationProcessor::class,
            name: 'api_prestation_modifier',
        ),
    ],
)]
#[ORM\Entity]
#[ORM\Table(name: 'service')]
class Prestation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class)]
    #[ORM\JoinTable(name: 'service_oeuvre_expo')]
    #[ORM\JoinColumn(name: 'service_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'oeuvre_id', onDelete: 'CASCADE')]
    private Collection $oeuvreExpo;

    /** @var Collection<int, ChampSupplementaire> */
    #[ORM\OneToMany(mappedBy: 'prestation', targetEntity: ChampSupplementaire::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $champsSupplementaires;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $artiste,
        #[ORM\Column]
        private string $titre,
        #[ORM\Column]
        private bool $estActif,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null,
        #[ORM\Column(nullable: true)]
        private ?string $domaine = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $conditions = null,
        #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
        private ?string $prixBase = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $liensImage = [],
        #[ORM\Column(nullable: true)]
        private ?int $placesDisponible = null,
    ) {
        if ($estActif && (trim($description ?? '') === '' || trim($conditions ?? '') === '')) {
            throw new \InvalidArgumentException('Une prestation active requiert une description et des conditions.');
        }
        $this->oeuvreExpo = new ArrayCollection();
        $this->champsSupplementaires = new ArrayCollection();
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getId(): ?int
    {
        return $this->id;
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getDescription(): ?string
    {
        return $this->description;
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getDomaine(): ?string
    {
        return $this->domaine;
    }

    #[Groups(['prestation:lire'])]
    public function getConditions(): ?string
    {
        return $this->conditions;
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getPrixBase(): ?string
    {
        return $this->prixBase;
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getLiensImage(): array
    {
        return $this->liensImage;
    }

    #[Groups(['prestation:lire'])]
    public function getPlacesDisponible(): ?int
    {
        return $this->placesDisponible;
    }

    public function reserverUnePlace(): void
    {
        if ($this->placesDisponible === null) {
            return;
        }
        if ($this->placesDisponible === 0) {
            throw new \InvalidArgumentException('Cette prestation est complète.');
        }
        --$this->placesDisponible;
    }

    /** @return list<Oeuvre> */
    #[Groups(['prestation:lire'])]
    public function getOeuvreExpo(): array
    {
        return $this->oeuvreExpo->getValues();
    }

    public function exposerOeuvre(Oeuvre $oeuvre): void
    {
        if (!$this->oeuvreExpo->contains($oeuvre)) {
            $this->oeuvreExpo->add($oeuvre);
        }
    }

    public function retirerOeuvreExposee(Oeuvre $oeuvre): void
    {
        $this->oeuvreExpo->removeElement($oeuvre);
    }

    /** @return list<ChampSupplementaire> */
    #[Groups(['prestation:lire'])]
    public function getChampsSupplementaires(): array
    {
        return $this->champsSupplementaires->getValues();
    }

    public function ajouterChampSupplementaire(ChampSupplementaire $champ): void
    {
        if ($champ->getPrestation() !== $this) {
            throw new \InvalidArgumentException('Cette relation appartient à un autre objet.');
        }
        if (!$this->champsSupplementaires->contains($champ)) {
            $this->champsSupplementaires->add($champ);
        }
    }

    public function retirerChampSupplementaire(ChampSupplementaire $champ): void
    {
        $this->champsSupplementaires->removeElement($champ);
    }

    #[Groups(['prestation:lire'])]
    public function getArtiste(): Utilisateur
    {
        return $this->artiste;
    }

    #[Groups(['prestation:catalogue'])]
    public function getPseudoArtiste(): ?string
    {
        return $this->artiste->getPseudo();
    }

    #[Groups(['prestation:lire', 'prestation:catalogue'])]
    public function getTitre(): string
    {
        return $this->titre;
    }

    public function estActif(): bool
    {
        return $this->estActif;
    }
}
