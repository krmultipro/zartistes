<?php

declare(strict_types=1);

namespace App\Authentification\Security;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Repository\ModStatusRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Appelé par Symfony à chaque authentification (connexion ET chaque requête avec un jeton JWT),
 * déclaré dans security.yaml (user_checker). Refuse l'accès aux comptes suspendus ou bannis.
 */
final class UtilisateurChecker implements UserCheckerInterface
{
    public function __construct(private readonly ModStatusRepository $sanctions)
    {
    }

    public function checkPreAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof Utilisateur) {
            return;
        }

        $sanction = $this->sanctions->trouverSanctionBloquante($user);
        if ($sanction === null) {
            return;
        }

        $fin = $sanction->getFinSanction();
        $message = match (true) {
            $fin === null => 'Votre compte a été banni.',
            strtoupper($sanction->getType()) === 'BANNISSEMENT' => sprintf('Votre compte est banni jusqu\'au %s.', $fin->format('d/m/Y à H:i')),
            default => sprintf('Votre compte est suspendu jusqu\'au %s.', $fin->format('d/m/Y à H:i')),
        };

        // Ce message est renvoyé tel quel au client (401) : pas d'information sensible dedans.
        throw new CustomUserMessageAccountStatusException($message.' Motif : '.$sanction->getMessageModeration());
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
