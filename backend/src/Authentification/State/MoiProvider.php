<?php

declare(strict_types=1);

namespace App\Authentification\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Authentification\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Fournit l'utilisateur connecté (déduit du jeton JWT) pour GET /api/moi.
 *
 * @implements ProviderInterface<Utilisateur>
 */
final class MoiProvider implements ProviderInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Utilisateur
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Utilisateur ? $utilisateur : null;
    }
}
