<?php

declare(strict_types=1);

namespace App\Moderation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Repository\DemandeAccesArtisteRepository;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * GET /api/moi/demandes-acces : demandes de l'utilisateur connecté, les plus récentes d'abord.
 * Permet de voir le statut et le message de l'admin (motif du refus) en attendant les notifications.
 *
 * @implements ProviderInterface<DemandeAccesArtiste>
 */
final class MesDemandesAccesProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly DemandeAccesArtisteRepository $demandes,
    ) {
    }

    /** @return list<DemandeAccesArtiste> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Utilisateur ? $this->demandes->demandesDe($utilisateur) : [];
    }
}
