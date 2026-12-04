<?php

declare(strict_types=1);

namespace App\Authentification\EventListener;

use App\Authentification\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limite les essais de mot de passe sur les routes qui le redemandent (protection contre la force brute).
 *
 * La connexion est déjà protégée (login_throttling). Mais avec un jeton volé, on pourrait essayer
 * des milliers de mots de passe sur « changer mon mot de passe » ou « supprimer mon compte ».
 * Ici : 5 essais par utilisateur toutes les 15 minutes (config/packages/rate_limiter.yaml).
 *
 * Fonctionnement : à chaque requête sur ces routes, on « consomme » un essai dans le compteur de
 * l'utilisateur. Compteur épuisé → 429 Too Many Requests, AVANT toute vérification du mot de passe.
 * Tous les essais comptent (même réussis) : changer 5 fois son mot de passe en 15 minutes n'est
 * pas un usage normal.
 *
 * Priorité 5 : après le pare-feu de Symfony (priorité 8, qui identifie l'utilisateur grâce au
 * jeton) et avant le traitement de la requête par API Platform.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 5)]
final class LimiteEssaisMotDePasseListener
{
    private const ROUTES = ['api_moi_mot_de_passe', 'api_moi_suppression'];

    public function __construct(
        private readonly Security $security,
        #[Autowire(service: 'limiter.verification_mot_de_passe')]
        private readonly RateLimiterFactory $limiteur,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!\in_array($event->getRequest()->attributes->get('_route'), self::ROUTES, true)) {
            return;
        }

        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            return;   // pas connecté : la route répondra 401
        }

        // Un compteur par utilisateur (clé = son id).
        $essai = $this->limiteur->create((string) $utilisateur->getId())->consume();
        if (!$essai->isAccepted()) {
            $attente = max(1, $essai->getRetryAfter()->getTimestamp() - time());
            throw new TooManyRequestsHttpException(
                $attente,   // en-tête Retry-After (secondes)
                sprintf('Trop de tentatives. Réessayez dans %d minute(s).', (int) ceil($attente / 60)),
            );
        }
    }
}
