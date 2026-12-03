<?php

declare(strict_types=1);

namespace App\Authentification\EventListener;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Transforme deux erreurs de PostgreSQL liées aux accès simultanés en réponse 409 Conflict
 * (au lieu d'une erreur 500 qui afficherait « Internal Server Error »).
 *
 * 1. Doublon (code SQL 23505) : deux personnes s'inscrivent au même instant avec le même email.
 *    Les deux passent la validation (UniqueEntity fait un SELECT : aucun compte n'existe encore),
 *    puis la base refuse le second INSERT grâce à sa contrainte UNIQUE. C'est la base qui garantit
 *    l'unicité ; ici on donne simplement une réponse propre au client.
 *
 * 2. Attente d'un verrou trop longue (code SQL 55P03, déclenché si un « lock_timeout » est réglé) :
 *    la ligne est verrouillée par une autre requête (voir TraiterDemandeAccesProcessor).
 *
 * Le message SQL d'origine n'est jamais renvoyé : il dévoilerait la structure de la base.
 * S'applique à toute l'API, donc aussi aux autres modules.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final class ConflitBaseDeDonneesListener
{
    private const VERROU_NON_OBTENU = '55P03';

    public function __invoke(ExceptionEvent $event): void
    {
        $erreur = $event->getThrowable();

        if ($erreur instanceof UniqueConstraintViolationException) {
            $event->setThrowable(new ConflictHttpException(
                'Cette valeur vient d\'être enregistrée par une autre requête (par exemple un email ou un identifiant déjà pris). Modifiez-la puis réessayez.',
                $erreur,
            ));

            return;
        }

        if ($erreur instanceof DriverException && $erreur->getSQLState() === self::VERROU_NON_OBTENU) {
            $event->setThrowable(new ConflictHttpException(
                'Cette donnée est en cours de modification par une autre requête. Réessayez dans un instant.',
                $erreur,
            ));
        }
    }
}
