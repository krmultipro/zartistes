<?php

declare(strict_types=1);

namespace App\Authentification\EventListener;

use App\Authentification\Entity\Utilisateur;
use App\Authentification\Repository\UtilisateurRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Coupe toutes les sessions (jetons JWT) d'un utilisateur quand son mot de passe change.
 *
 * Un jeton JWT reste valable jusqu'à son expiration : le serveur ne garde pas la liste des jetons.
 * Pour pouvoir en « révoquer », on y recopie une VERSION du mot de passe :
 *  1. à la création du jeton → on y ajoute la date du dernier changement de mot de passe ;
 *  2. à chaque requête → on compare avec la date actuelle du compte.
 *     Différente = le mot de passe a changé depuis la création du jeton → jeton refusé (401).
 *
 * Les deux méthodes sont appelées par LexikJWTAuthenticationBundle (ses « événements »).
 */
final class SessionsMotDePasseListener
{
    /** Nom de la donnée ajoutée dans le jeton. */
    public const VERSION = 'versionMotDePasse';

    public function __construct(private readonly UtilisateurRepository $utilisateurs)
    {
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function ajouterVersionAuJeton(JWTCreatedEvent $event): void
    {
        $utilisateur = $event->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            return;
        }

        $donnees = $event->getData();
        $donnees[self::VERSION] = self::version($utilisateur);
        $event->setData($donnees);
    }

    #[AsEventListener(event: Events::JWT_DECODED)]
    public function verifierVersionDuJeton(JWTDecodedEvent $event): void
    {
        $donnees = $event->getPayload();
        // « username » = l'email (identifiant de connexion), mis dans le jeton par Lexik.
        $utilisateur = $this->utilisateurs->findOneBy(['email' => $donnees['username'] ?? null]);
        if (!$utilisateur instanceof Utilisateur) {
            return;   // compte introuvable (ex. supprimé) : Lexik répond déjà 401
        }

        if (($donnees[self::VERSION] ?? 0) !== self::version($utilisateur)) {
            $event->markAsInvalid();   // → 401 « Invalid JWT Token »
        }
    }

    /** Date du dernier changement en secondes (0 si jamais changé). */
    private static function version(Utilisateur $utilisateur): int
    {
        return $utilisateur->getMotDePasseModifieLe()?->getTimestamp() ?? 0;
    }
}
