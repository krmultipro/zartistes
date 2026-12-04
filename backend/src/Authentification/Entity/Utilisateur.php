<?php

declare(strict_types=1);

namespace App\Authentification\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\Authentification\Dto\ChangementMotDePasseDto;
use App\Authentification\Dto\InscriptionDto;
use App\Authentification\Dto\SuppressionCompteDto;
use App\Authentification\Repository\UtilisateurRepository;
use App\Authentification\State\ChangerMotDePasseProcessor;
use App\Authentification\State\InscriptionProcessor;
use App\Authentification\State\MoiProvider;
use App\Authentification\State\SupprimerCompteProcessor;
use App\Moderation\Entity\Signalement;
use App\Oeuvre\Entity\Oeuvre;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/*
 * API Platform — groupes de sérialisation :
 *  - utilisateur:lire     → profil public (visible par tous, RM01) ;
 *  - utilisateur:prive    → données personnelles (email, rôles…), seulement pour l'utilisateur lui-même ;
 *  - utilisateur:modifier → champs que l'utilisateur peut changer via PATCH /api/moi.
 * Le mot de passe, le code de vérification et les relations ne sont dans aucun groupe : jamais exposés.
 * L'email et le mot de passe ne sont pas modifiables ici : ils demanderont une vérification par email.
 */
#[ApiResource(
    operations: [
        // Profil public d'un utilisateur.
        new Get(
            openapi: new Operation(
                summary: 'Voir le profil public d’un utilisateur',
                description: 'Affiche les informations publiques du profil. L’email et les rôles restent privés.',
            ),
            normalizationContext: ['groups' => ['utilisateur:lire']],
        ),
        // Utilisateur connecté (déduit du jeton JWT).
        new Get(
            uriTemplate: '/moi',
            openapi: new Operation(
                summary: 'Voir les informations de mon compte',
                description: 'Renvoie le profil du compte connecté, avec ses informations privées comme l’email et les rôles.',
            ),
            normalizationContext: ['groups' => ['utilisateur:lire', 'utilisateur:prive']],
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            provider: MoiProvider::class,
            name: 'api_moi',
        ),
        // Inscription : le JSON reçu est validé dans InscriptionDto, puis transformé par InscriptionProcessor.
        new Post(
            uriTemplate: '/inscription',
            openapi: new Operation(
                summary: 'Créer un compte',
                description: 'Inscrit un utilisateur avec son email, son mot de passe et un identifiant unique.',
            ),
            normalizationContext: ['groups' => ['utilisateur:lire', 'utilisateur:prive']],
            input: InscriptionDto::class,
            processor: InscriptionProcessor::class,
            name: 'api_inscription',
        ),
        // Modification de son propre profil. Le provider renvoie l'utilisateur du jeton :
        // impossible de modifier le profil de quelqu'un d'autre.
        // Seuls les champs envoyés sont modifiés (JSON Merge Patch).
        new Patch(
            uriTemplate: '/moi',
            openapi: new Operation(
                summary: 'Modifier mon profil',
                description: 'Met à jour les champs envoyés, par exemple le pseudo, la description ou la photo de profil.',
            ),
            normalizationContext: ['groups' => ['utilisateur:lire', 'utilisateur:prive']],
            denormalizationContext: ['groups' => ['utilisateur:modifier']],
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            // Sans identifiant dans l'URL, API Platform ne lit l'objet existant que pour GET :
            // read: true force l'appel à MoiProvider, sinon il tenterait de créer un nouvel utilisateur.
            read: true,
            provider: MoiProvider::class,
            name: 'api_moi_modifier',
        ),
        // Changement de mot de passe : l'ancien est exigé (ChangementMotDePasseDto).
        // Coupe les autres sessions et répond 200 avec un nouveau jeton {"token": "..."}.
        new Post(
            uriTemplate: '/moi/mot-de-passe',
            openapi: new Operation(
                summary: 'Changer mon mot de passe',
                description: 'Vérifie le mot de passe actuel, enregistre le nouveau et renvoie un nouveau jeton de connexion.',
            ),
            status: 200,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: ChangementMotDePasseDto::class,
            output: false,
            processor: ChangerMotDePasseProcessor::class,
            name: 'api_moi_mot_de_passe',
        ),
        // Suppression du compte (RGPD) : confirmée par le mot de passe, le compte est anonymisé. Répond 204.
        new Post(
            uriTemplate: '/moi/suppression',
            openapi: new Operation(
                summary: 'Supprimer mon compte',
                description: 'Confirme la suppression avec le mot de passe, anonymise le compte et ferme ses sessions.',
            ),
            status: 204,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: SuppressionCompteDto::class,
            output: false,
            processor: SupprimerCompteProcessor::class,
            name: 'api_moi_suppression',
        ),
    ],
)]
#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['identifiant'], message: 'Cet identifiant est déjà pris.')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['utilisateur:lire'])]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Groups(['utilisateur:prive'])]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    #[Groups(['utilisateur:prive'])]
    private array $roles = [];

    /**
     * @var string Mot de passe haché (jamais le mot de passe en clair)
     */
    #[ORM\Column]
    private ?string $motDePasse = null;

    // RM02 : identifiant unique, modifiable (mêmes règles qu'à l'inscription).
    #[ORM\Column(unique: true)]
    #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 50)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_.-]+$/', message: 'Lettres, chiffres, « _ », « . » et « - » uniquement.')]
    private string $identifiant;

    // Message de statut affiché sur le profil (CDC §4 : « son message de statut »).
    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
    #[Assert\Length(max: 150)]
    private ?string $statut = null;

    // Date du dernier changement de mot de passe (ou de la suppression du compte). Recopiée dans chaque
    // jeton JWT à sa création : si elle change, les jetons créés avant ne sont plus acceptés
    // (voir SessionsMotDePasseListener). Jamais exposée par l'API.
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $motDePasseModifieLe = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class, inversedBy: 'utilisateursFavoris')]
    #[ORM\JoinTable(name: 'utilisateur_favori')]
    private Collection $favoris;

    /** @var Collection<int, Utilisateur> */
    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'utilisateur_abonnement')]
    #[ORM\JoinColumn(name: 'abonne_id', nullable: false)]
    #[ORM\InverseJoinColumn(name: 'utilisateur_suivi_id', nullable: false)]
    private Collection $abonnements;

    /** @var Collection<int, Signalement> */
    #[ORM\OneToMany(mappedBy: 'auteur', targetEntity: Signalement::class)]
    private Collection $signalements;

    public function __construct(
        string $email,
        string $motDePasse,
        // RM03 : pseudo facultatif, doublons autorisés.
        #[ORM\Column(nullable: true)]
        #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
        #[Assert\Length(max: 50)]
        private ?string $pseudo = null,
        ?string $identifiant = null,
        array $roles = [],
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
        #[Assert\Length(max: 2000)]
        private ?string $description = null,
        // Pour l'instant un lien HTTPS vers l'image ; le téléversement viendra avec le service de stockage.
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
        #[Assert\Url(protocols: ['https'], requireTld: true, message: 'Lien invalide : une adresse https:// est attendue.')]
        #[Assert\Length(max: 2048)]
        private ?string $photoProfil = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
        #[Assert\Url(protocols: ['https'], requireTld: true, message: 'Lien invalide : une adresse https:// est attendue.')]
        #[Assert\Length(max: 2048)]
        private ?string $banniere = null,
        // Liens vers les réseaux sociaux : liste de 10 adresses https:// au maximum.
        #[ORM\Column(type: Types::JSONB)]
        #[Groups(['utilisateur:lire', 'utilisateur:modifier'])]
        #[Assert\Count(max: 10)]
        #[Assert\All([
            new Assert\Url(protocols: ['https'], requireTld: true, message: 'Lien invalide : une adresse https:// est attendue.'),
            new Assert\Length(max: 2048),
        ])]
        private array $reseaux = [],
        #[ORM\Column]
        #[Groups(['utilisateur:prive'])]
        private bool $emailEstVerifie = false,
        #[ORM\Column(nullable: true)]
        private ?string $codeVerification = null,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $codeExpiration = null,
    ) {
        if (password_get_info($motDePasse)['algo'] === null) {
            throw new \InvalidArgumentException('Un compte requiert un mot de passe haché.');
        }
        $this->email = $email;
        $this->motDePasse = $motDePasse;
        $this->roles = $roles;
        $this->identifiant = $identifiant ?? $email;
        $this->favoris = new ArrayCollection();
        $this->abonnements = new ArrayCollection();
        $this->signalements = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiant(): string
    {
        return $this->identifiant;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getPhotoProfil(): ?string
    {
        return $this->photoProfil;
    }

    public function getBanniere(): ?string
    {
        return $this->banniere;
    }

    public function getReseaux(): array
    {
        return $this->reseaux;
    }

    public function getEmailEstVerifie(): bool
    {
        return $this->emailEstVerifie;
    }

    public function getCodeVerification(): ?string
    {
        return $this->codeVerification;
    }

    public function getCodeExpiration(): ?DateTimeImmutable
    {
        return $this->codeExpiration;
    }

    /** @return list<Oeuvre> */
    public function getFavoris(): array
    {
        return $this->favoris->getValues();
    }

    public function ajouterFavori(Oeuvre $oeuvre): void
    {
        if (!$this->favoris->contains($oeuvre)) {
            $this->favoris->add($oeuvre);
            $oeuvre->ajouterAuxFavorisDe($this);
        }
    }

    public function retirerFavori(Oeuvre $oeuvre): void
    {
        if ($this->favoris->removeElement($oeuvre)) {
            $oeuvre->retirerDesFavorisDe($this);
        }
    }

    /** @return list<Utilisateur> */
    public function getAbonnements(): array
    {
        return $this->abonnements->getValues();
    }

    public function suivre(Utilisateur $utilisateur): void
    {
        if (!$this->abonnements->contains($utilisateur)) {
            $this->abonnements->add($utilisateur);
        }
    }

    public function nePlusSuivre(Utilisateur $utilisateur): void
    {
        $this->abonnements->removeElement($utilisateur);
    }

    /** @return list<Signalement> */
    public function getSignalements(): array
    {
        return $this->signalements->getValues();
    }

    public function ajouterSignalement(Signalement $signalement): void
    {
        if ($signalement->getAuteur() !== $this) {
            throw new \InvalidArgumentException('Cette relation appartient à un autre objet.');
        }
        if (!$this->signalements->contains($signalement)) {
            $this->signalements->add($signalement);
        }
    }

    public function getPseudo(): ?string
    {
        return $this->pseudo;
    }

    // ---- Modification du profil (utilisés par PATCH /api/moi) ----
    // Une chaîne vide est enregistrée comme null : « effacer le champ ».

    public function setIdentifiant(string $identifiant): static
    {
        $this->identifiant = trim($identifiant);

        return $this;
    }

    public function setPseudo(?string $pseudo): static
    {
        $this->pseudo = self::videVersNull($pseudo);

        return $this;
    }

    public function setDescription(?string $description): static
    {
        $this->description = self::videVersNull($description);

        return $this;
    }

    public function setPhotoProfil(?string $photoProfil): static
    {
        $this->photoProfil = self::videVersNull($photoProfil);

        return $this;
    }

    public function setBanniere(?string $banniere): static
    {
        $this->banniere = self::videVersNull($banniere);

        return $this;
    }

    /** @param list<string> $reseaux */
    public function setReseaux(array $reseaux): static
    {
        $this->reseaux = array_values($reseaux);

        return $this;
    }

    /**
     * Exposé dans le profil public sous le nom « artiste » : indique à React s'il doit charger
     * GET /api/utilisateurs/{id}/profil-artiste. Ne révèle pas les autres rôles (admin…).
     */
    #[Groups(['utilisateur:lire'])]
    public function isArtiste(): bool
    {
        return \in_array('ROLE_ARTISTE', $this->roles, true);
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(?string $statut): static
    {
        $this->statut = self::videVersNull($statut);

        return $this;
    }

    /**
     * Changement de mot de passe DÉCIDÉ PAR L'UTILISATEUR : enregistre le nouveau hash et la date,
     * ce qui rend inutilisables les jetons créés avant (toutes les autres sessions sont coupées).
     * À ne pas confondre avec setPassword(), utilisé par upgradePassword() quand Symfony re-hache
     * le MÊME mot de passe avec un algorithme plus récent : là, aucune session ne doit être coupée.
     */
    public function modifierMotDePasse(string $nouveauHash): void
    {
        $this->motDePasse = $nouveauHash;
        $this->motDePasseModifieLe = new DateTimeImmutable();
    }

    public function getMotDePasseModifieLe(): ?DateTimeImmutable
    {
        return $this->motDePasseModifieLe;
    }

    /**
     * Suppression du compte (RGPD) : efface toutes les données personnelles de la ligne.
     * Appelée uniquement par le service SuppressionCompte, qui fournit des valeurs uniques et un
     * mot de passe que personne ne connaît. La ligne est conservée pour les commandes, messages…
     */
    public function anonymiser(string $email, string $identifiant, string $motDePasseInutilisable): void
    {
        $this->email = $email;
        $this->identifiant = $identifiant;
        $this->modifierMotDePasse($motDePasseInutilisable);
        $this->roles = [];
        $this->pseudo = 'Compte supprimé';
        $this->description = null;
        $this->photoProfil = null;
        $this->banniere = null;
        $this->reseaux = [];
        $this->statut = null;
        $this->emailEstVerifie = false;
        $this->codeVerification = null;
        $this->codeExpiration = null;
    }

    private static function videVersNull(?string $valeur): ?string
    {
        $valeur = $valeur === null ? null : trim($valeur);

        return $valeur === '' ? null : $valeur;
    }

    // ---- Code identique à celui généré par make:user (MakerBundle 1.68) ----

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->motDePasse;
    }

    public function setPassword(string $motDePasse): static
    {
        $this->motDePasse = $motDePasse;

        return $this;
    }

    /**
     * Ensure the session doesn't contain actual password hashes by CRC32C-hashing them, as supported since Symfony 7.3.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0motDePasse"] = hash('crc32c', $this->motDePasse);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // @deprecated, to be removed when upgrading to Symfony 8
    }
}
