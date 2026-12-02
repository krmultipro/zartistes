<?php

declare(strict_types=1);

namespace App\Authentification\Entity;

use App\Authentification\Repository\UtilisateurRepository;
use App\Moderation\Entity\Signalement;
use App\Oeuvre\Entity\Oeuvre;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(unique: true)]
    private string $identifiant;

    /** @var Collection<int, Oeuvre> */
    #[ORM\ManyToMany(targetEntity: Oeuvre::class, inversedBy: 'utilisateursFavoris')]
    #[ORM\JoinTable(name: 'utilisateur_favori')]
    private Collection $favori;

    /** @var Collection<int, Utilisateur> */
    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'utilisateur_abonnement')]
    #[ORM\JoinColumn(name: 'abonne_id', nullable: false)]
    #[ORM\InverseJoinColumn(name: 'utilisateur_suivi_id', nullable: false)]
    private Collection $abonnement;

    /** @var Collection<int, Signalement> */
    #[ORM\OneToMany(mappedBy: 'auteur', targetEntity: Signalement::class)]
    private Collection $signalements;

    public function __construct(
        string $email,
        string $password,
        #[ORM\Column(nullable: true)]
        private ?string $pseudo = null,
        ?string $identifiant = null,
        array $roles = [],
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $photoProfil = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $banniere = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $reseaux = [],
        #[ORM\Column]
        private bool $emailEstVerifie = false,
        #[ORM\Column(nullable: true)]
        private ?string $codeVerification = null,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $codeExpiration = null,
    ) {
        if (password_get_info($password)['algo'] === null) {
            throw new \InvalidArgumentException('Un compte requiert un mot de passe haché.');
        }
        $this->email = $email;
        $this->password = $password;
        $this->roles = $roles;
        $this->identifiant = $identifiant ?? $email;
        $this->favori = new ArrayCollection();
        $this->abonnement = new ArrayCollection();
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
    public function getFavori(): array
    {
        return $this->favori->getValues();
    }

    public function ajouterFavori(Oeuvre $oeuvre): void
    {
        if (!$this->favori->contains($oeuvre)) {
            $this->favori->add($oeuvre);
            $oeuvre->ajouterAuxFavorisDe($this);
        }
    }

    public function retirerFavori(Oeuvre $oeuvre): void
    {
        if ($this->favori->removeElement($oeuvre)) {
            $oeuvre->retirerDesFavorisDe($this);
        }
    }

    /** @return list<Utilisateur> */
    public function getAbonnement(): array
    {
        return $this->abonnement->getValues();
    }

    public function suivre(Utilisateur $utilisateur): void
    {
        if (!$this->abonnement->contains($utilisateur)) {
            $this->abonnement->add($utilisateur);
        }
    }

    public function nePlusSuivre(Utilisateur $utilisateur): void
    {
        $this->abonnement->removeElement($utilisateur);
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
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Ensure the session doesn't contain actual password hashes by CRC32C-hashing them, as supported since Symfony 7.3.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // @deprecated, to be removed when upgrading to Symfony 8
    }
}
