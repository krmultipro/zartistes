<?php

declare(strict_types=1);

namespace App\Authentification\Entity;

use App\Moderation\Entity\Signalement;
use App\Oeuvre\Entity\Oeuvre;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Utilisateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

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
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
        #[ORM\Column(name: 'mdp')]
        private string $motDePasseHache,
        #[ORM\Column(nullable: true)]
        private ?string $pseudo = null,
        ?string $identifiant = null,
        #[ORM\Column]
        private string $role = 'ROLE_USER',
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
        if (password_get_info($motDePasseHache)['algo'] === null) {
            throw new \InvalidArgumentException('Un compte requiert un mot de passe haché.');
        }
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

    public function getMotDePasseHache(): string
    {
        return $this->motDePasseHache;
    }

    public function getRole(): string
    {
        return $this->role;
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

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPseudo(): ?string
    {
        return $this->pseudo;
    }
}
