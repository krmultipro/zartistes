<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/notifications',
            openapi: new Operation(
                summary: 'Lire mes notifications',
                description: 'Affiche les notifications destinées au compte connecté, de la plus récente à la plus ancienne.',
            ),
            order: ['id' => 'DESC'],
        ),
    ],
    normalizationContext: ['groups' => ['notification:lire']],
    security: "is_granted('ROLE_USER')",
)]
#[ORM\Entity]
class Notification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    #[Groups(['notification:lire'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['notification:lire'])]
    private \DateTimeImmutable $dateCreation;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Utilisateur $destinataire,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Commande $commande,
        #[ORM\Column(type: Types::TEXT)]
        #[Groups(['notification:lire'])]
        private string $message,
    ) {
        $this->dateCreation = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    #[Groups(['notification:lire'])]
    public function getCommandeId(): int
    {
        return $this->commande->getId();
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }
}
