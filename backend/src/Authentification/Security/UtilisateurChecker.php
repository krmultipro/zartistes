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
    /**
     * Les dates sont enregistrées en UTC (heure universelle) ; on les affiche à l'heure de La Réunion
     * (UTC+4), sinon l'utilisateur lirait une heure fausse de 4 heures.
     */
    public const FUSEAU_AFFICHAGE = 'Indian/Reunion';

    /** « 05/12/2026 à 14:00 » à l'heure de La Réunion. */
    public static function formaterDate(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone(self::FUSEAU_AFFICHAGE))->format('d/m/Y à H:i');
    }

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
            strtoupper($sanction->getType()) === 'BANNISSEMENT' => sprintf('Votre compte est banni jusqu\'au %s.', self::formaterDate($fin)),
            default => sprintf('Votre compte est suspendu jusqu\'au %s.', self::formaterDate($fin)),
        };

        // Ce message est renvoyé tel quel au client (401) : pas d'information sensible dedans.
        throw new CustomUserMessageAccountStatusException($message.' Motif : '.$sanction->getMessageModeration());
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
