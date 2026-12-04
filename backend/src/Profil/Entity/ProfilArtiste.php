<?php

declare(strict_types=1);

namespace App\Profil\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Oeuvre\Entity\Oeuvre;
use App\Profil\State\MonProfilArtisteProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/*
 * API Platform — profil artiste de l'utilisateur connecté.
 * Les attributs et les méthodes ajoutés ne changent AUCUNE colonne : le modèle de données est identique.
 *
 *  - profil_artiste:public   → ce que voit tout le monde : domaine, accepteCommandeExterne, disponibilite
 *                              (+ profil public de l'utilisateur via utilisateur:lire)
 *  - profil_artiste:lire     → pour l'artiste lui-même : le public + stripeConnecte
 *  - profil_artiste:modifier → accepteCommandeExterne (RM06) et disponibilite
 *
 * Non modifiables ici : domaine (attribué par l'admin), idCompteStripe (rempli par Stripe, jamais exposé),
 * portfolio (géré par les routes des œuvres).
 */
#[ApiResource(
    operations: [
        // Profil artiste public (RM01 : consultable sans compte), à partir de l'id de l'UTILISATEUR.
        // Le Link fait la jointure : ProfilArtiste.utilisateur = {id}. 404 si l'utilisateur n'est pas artiste.
        new Get(
            uriTemplate: '/utilisateurs/{id}/profil-artiste',
            openapi: new Operation(
                summary: 'Découvrir un artiste',
                description: 'Affiche son domaine artistique, sa disponibilité et son choix d’accepter ou de refuser les demandes externes.',
            ),
            uriVariables: ['id' => new Link(fromClass: Utilisateur::class, toProperty: 'utilisateur')],
            normalizationContext: ['groups' => ['profil_artiste:public', 'utilisateur:lire']],
            name: 'api_profil_artiste_public',
        ),
        new Get(
            uriTemplate: '/moi/profil-artiste',
            openapi: new Operation(
                summary: 'Voir mon profil artiste',
                description: 'L’artiste connecté peut consulter ses informations professionnelles et vérifier si son compte Stripe est connecté.',
            ),
            normalizationContext: ['groups' => ['profil_artiste:public', 'profil_artiste:lire', 'utilisateur:lire']],
            security: "is_granted('ROLE_ARTISTE')",
            provider: MonProfilArtisteProvider::class,
            name: 'api_profil_artiste_moi',
        ),
        // Sans identifiant dans l'URL, read: true est nécessaire pour qu'API Platform charge
        // le profil existant via le provider (même raison que PATCH /api/moi).
        new Patch(
            uriTemplate: '/moi/profil-artiste',
            openapi: new Operation(
                summary: 'Régler ma disponibilité',
                description: 'L’artiste peut modifier sa disponibilité affichée et choisir s’il accepte les demandes externes.',
            ),
            normalizationContext: ['groups' => ['profil_artiste:public', 'profil_artiste:lire', 'utilisateur:lire']],
            denormalizationContext: ['groups' => ['profil_artiste:modifier']],
            security: "is_granted('ROLE_ARTISTE')",
            read: true,
            provider: MonProfilArtisteProvider::class,
            name: 'api_profil_artiste_moi_modifier',
        ),
    ],
)]
#[ORM\Entity]
class ProfilArtiste
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['profil_artiste:public'])]
    private ?int $id = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class)]
    #[ORM\JoinTable(name: 'profil_artiste_portfolio')]
    private Collection $portfolio;

    // Disponibilité du moment, en complément du statut de l'utilisateur
    // (ex. « Commandes ouvertes jusqu'au 20/12 », « Complet pour décembre »).
    // Permet de garder le statut pour un autre message.
    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['profil_artiste:public', 'profil_artiste:modifier'])]
    #[Assert\Length(max: 100)]
    private ?string $disponibilite = null;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, unique: true)]
        #[Groups(['profil_artiste:public'])]
        private Utilisateur $utilisateur,
        #[ORM\Column]
        #[Groups(['profil_artiste:public'])]
        private string $domaine,
        // RM06 : l'artiste choisit s'il accepte les commandes externes (clients sans compte).
        // Public : un visiteur sans compte doit savoir s'il peut commander (RM07).
        #[ORM\Column]
        #[Groups(['profil_artiste:public', 'profil_artiste:modifier'])]
        private bool $accepteCommandeExterne = false,
        #[ORM\Column(nullable: true)]
        private ?string $idCompteStripe = null,
    ) {
        $this->portfolio = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getDomaine(): string
    {
        return $this->domaine;
    }

    public function getAccepteCommandeExterne(): bool
    {
        return $this->accepteCommandeExterne;
    }

    public function getIdCompteStripe(): ?string
    {
        return $this->idCompteStripe;
    }

    /** @return list<Oeuvre> */
    public function getPortfolio(): array
    {
        return $this->portfolio->getValues();
    }

    public function ajouterAuPortfolio(Oeuvre $oeuvre): void
    {
        if (!$this->portfolio->contains($oeuvre)) {
            $this->portfolio->add($oeuvre);
        }
    }

    public function retirerDuPortfolio(Oeuvre $oeuvre): void
    {
        $this->portfolio->removeElement($oeuvre);
    }

    // ---- Ajouts pour l'API (aucune colonne modifiée) ----

    public function getDisponibilite(): ?string
    {
        return $this->disponibilite;
    }

    /** Utilisé par PATCH /api/moi/profil-artiste. Une chaîne vide efface la disponibilité. */
    public function setDisponibilite(?string $disponibilite): static
    {
        $disponibilite = $disponibilite === null ? null : trim($disponibilite);
        $this->disponibilite = $disponibilite === '' ? null : $disponibilite;

        return $this;
    }

    /** Utilisé par PATCH /api/moi/profil-artiste. */
    public function setAccepteCommandeExterne(bool $accepteCommandeExterne): static
    {
        $this->accepteCommandeExterne = $accepteCommandeExterne;

        return $this;
    }

    /**
     * Exposé dans l'API sous le nom « stripeConnecte » : indique si l'artiste peut recevoir des paiements,
     * sans jamais révéler l'identifiant du compte Stripe.
     */
    #[Groups(['profil_artiste:lire'])]
    public function isStripeConnecte(): bool
    {
        return $this->idCompteStripe !== null;
    }
}
