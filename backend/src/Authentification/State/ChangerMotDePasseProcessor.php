<?php

declare(strict_types=1);

namespace App\Authentification\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Dto\ChangementMotDePasseDto;
use App\Authentification\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * POST /api/moi/mot-de-passe : l'ancien mot de passe et la robustesse du nouveau ont déjà été
 * vérifiés par la validation de ChangementMotDePasseDto. Il ne reste qu'à hacher et enregistrer.
 *
 * Le changement coupe TOUTES les sessions, y compris celle en cours (voir SessionsMotDePasseListener).
 * On renvoie donc un nouveau jeton : l'utilisateur reste connecté sur l'appareil où il a fait le
 * changement, et il est déconnecté partout ailleurs.
 *
 * @implements ProcessorInterface<ChangementMotDePasseDto, JsonResponse>
 */
final class ChangerMotDePasseProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly UserPasswordHasherInterface $hacheur,
        private readonly EntityManagerInterface $em,
        private readonly JWTTokenManagerInterface $jetons,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        \assert($data instanceof ChangementMotDePasseDto);
        $utilisateur = $this->security->getUser();
        \assert($utilisateur instanceof Utilisateur);

        // Même hachage qu'à l'inscription (algorithme « auto » de security.yaml) + date du changement.
        $utilisateur->modifierMotDePasse($this->hacheur->hashPassword($utilisateur, $data->nouveauMotDePasse));
        $this->em->flush();

        // TODO (notifications) : prévenir par email que le mot de passe a changé.

        // Nouveau jeton, créé APRÈS le changement : il contient la nouvelle version du mot de passe.
        return new JsonResponse(['token' => $this->jetons->create($utilisateur)]);
    }
}
