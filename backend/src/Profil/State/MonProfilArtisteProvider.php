<?php

declare(strict_types=1);

namespace App\Profil\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Authentification\Entity\Utilisateur;
use App\Profil\Entity\ProfilArtiste;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Fournit le profil artiste de l'utilisateur connecté (GET et PATCH /api/moi/profil-artiste).
 * Comme pour /api/moi, l'URL ne contient pas d'identifiant : impossible de lire ou modifier
 * le profil artiste de quelqu'un d'autre.
 *
 * @implements ProviderInterface<ProfilArtiste>
 */
final class MonProfilArtisteProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProfilArtiste
    {
        $utilisateur = $this->security->getUser();
        $profil = $utilisateur instanceof Utilisateur
            ? $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $utilisateur])
            : null;

        // Cas possible : un admin (qui a les droits artiste par la hiérarchie) sans profil artiste.
        if (!$profil instanceof ProfilArtiste) {
            throw new NotFoundHttpException('Aucun profil artiste n\'est associé à ce compte.');
        }

        return $profil;
    }
}
