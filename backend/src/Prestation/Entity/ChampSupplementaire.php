<?php

declare(strict_types=1);

namespace App\Prestation\Entity;

use App\Prestation\Enum\TypeChampSupplementaire;
use App\Prestation\Repository\ChampSupplementaireRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: ChampSupplementaireRepository::class)]
class ChampSupplementaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param list<array{code: string, libelle: string}> $options */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'champsSupplementaires')]
        #[ORM\JoinColumn(name: 'service_id', nullable: false)]
        private Prestation $prestation,
        #[ORM\Column]
        private string $categorie,
        #[ORM\Column(enumType: TypeChampSupplementaire::class)]
        private TypeChampSupplementaire $type,
        #[ORM\Column]
        private bool $estObligatoire = false,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null,
        #[ORM\Column(type: Types::JSONB)]
        private array $options = [],
        #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
        private string $prixSupplementaire = '0.00',
    ) {
        $this->verifierOptions($type, $options);
        $prestation->ajouterChampSupplementaire($this);
    }

    #[Groups(['prestation:lire'])]
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPrestation(): Prestation
    {
        return $this->prestation;
    }

    #[Groups(['prestation:lire'])]
    public function getCategorie(): string
    {
        return $this->categorie;
    }

    #[Groups(['prestation:lire'])]
    public function getType(): TypeChampSupplementaire
    {
        return $this->type;
    }

    public function estObligatoire(): bool
    {
        return $this->estObligatoire;
    }

    #[Groups(['prestation:lire'])]
    public function getEstObligatoire(): bool
    {
        return $this->estObligatoire();
    }

    #[Groups(['prestation:lire'])]
    public function getDescription(): ?string
    {
        return $this->description;
    }

    #[Groups(['prestation:lire'])]
    public function getOptions(): array
    {
        return $this->options;
    }

    #[Groups(['prestation:lire'])]
    public function getPrixSupplementaire(): string
    {
        return $this->prixSupplementaire;
    }

    /** @param list<array{code: string, libelle: string}> $options */
    public function configurer(
        string $categorie,
        ?string $description,
        TypeChampSupplementaire $type,
        bool $estObligatoire,
        array $options,
        ?string $prixSupplementaire = null,
    ): void {
        $this->verifierOptions($type, $options);
        $this->categorie = $categorie;
        $this->description = $description;
        $this->type = $type;
        $this->estObligatoire = $estObligatoire;
        $this->options = $options;
        $this->prixSupplementaire = $prixSupplementaire ?? $this->prixSupplementaire;
    }

    private function verifierOptions(TypeChampSupplementaire $type, array $options): void
    {
        if (!array_is_list($options)) {
            throw new InvalidArgumentException('Les options doivent former une liste.');
        }
        if ($type === TypeChampSupplementaire::TEXTE && $options !== []) {
            throw new InvalidArgumentException('Un champ texte ne peut pas contenir d’options.');
        }

        $codesUtilises = [];
        foreach ($options as $option) {
            $code = $option['code'] ?? null;
            $libelle = $option['libelle'] ?? null;
            if (!is_string($code) || trim($code) === '' || !is_string($libelle) || trim($libelle) === '') {
                throw new InvalidArgumentException('Chaque option doit avoir un code et un libellé.');
            }
            if (isset($codesUtilises[$code])) {
                throw new InvalidArgumentException("Le code « $code » apparaît plusieurs fois dans ce champ.");
            }
            $codesUtilises[$code] = true;
        }
    }

    public function verifierReponse(mixed $reponse): void
    {
        $codes = array_column($this->options, 'code');
        $valide = match ($this->type) {
            TypeChampSupplementaire::TEXTE => is_string($reponse) && (!$this->estObligatoire || trim($reponse) !== ''),
            TypeChampSupplementaire::CHOIX_UNIQUE => in_array($reponse, $codes, true),
            TypeChampSupplementaire::CHOIX_MULTIPLE => $this->choixMultipleValide($reponse, $codes),
        };

        if (!$valide) {
            throw new InvalidArgumentException("Réponse invalide pour le champ « {$this->categorie} ».");
        }
    }

    private function choixMultipleValide(mixed $reponse, array $codes): bool
    {
        if (!is_array($reponse) || !array_is_list($reponse) || ($this->estObligatoire && $reponse === [])) {
            return false;
        }
        foreach ($reponse as $choix) {
            if (!in_array($choix, $codes, true)) {
                return false;
            }
        }

        return true;
    }
}
