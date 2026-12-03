<?php

declare(strict_types=1);

namespace App\Authentification\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Dto\SuppressionCompteDto;
use App\Authentification\Entity\Utilisateur;
use App\Authentification\Service\SuppressionCompte;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * POST /api/moi/suppression : le mot de passe a déjà été vérifié par la validation de SuppressionCompteDto.
 * Répond 204 (aucun contenu) : il n'y a plus rien à renvoyer.
 *
 * @implements ProcessorInterface<SuppressionCompteDto, null>
 */
final class SupprimerCompteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly SuppressionCompte $suppression,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        \assert($data instanceof SuppressionCompteDto);
        $utilisateur = $this->security->getUser();
        \assert($utilisateur instanceof Utilisateur);

        $this->suppression->anonymiser($utilisateur);

        return null;
    }
}
