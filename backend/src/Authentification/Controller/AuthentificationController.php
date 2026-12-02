<?php

declare(strict_types=1);

namespace App\Authentification\Controller;

use App\Authentification\Dto\InscriptionDto;
use App\Authentification\Entity\Utilisateur;
use App\Authentification\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Endpoints d'authentification consommés par React.
 * La connexion (POST /api/connexion) n'est pas ici : elle est gérée par le
 * pare-feu « connexion » de security.yaml, qui renvoie directement le jeton JWT.
 */
// format: 'json' -> les erreurs (validation 422, 404…) sont renvoyées en JSON et non en page HTML.
#[Route('/api', format: 'json')]
final class AuthentificationController extends AbstractController
{
    #[Route('/inscription', name: 'api_inscription', methods: ['POST'])]
    public function inscription(
        #[MapRequestPayload] InscriptionDto $donnees,
        UtilisateurRepository $utilisateurs,
        PasswordHasherFactoryInterface $hacheurs,
        EntityManagerInterface $em,
    ): JsonResponse {
        $erreurs = [];
        if ($utilisateurs->emailExiste($donnees->email)) {
            $erreurs['email'] = 'Cet email est déjà utilisé.';
        }
        if ($utilisateurs->identifiantExiste($donnees->identifiant)) {
            $erreurs['identifiant'] = 'Cet identifiant est déjà pris.';
        }
        if ($erreurs !== []) {
            return $this->json(['erreurs' => $erreurs], Response::HTTP_CONFLICT);
        }

        // L'entité exige un mot de passe déjà haché : on hache avant de la construire.
        $hache = $hacheurs->getPasswordHasher(Utilisateur::class)->hash($donnees->motDePasse);

        $utilisateur = new Utilisateur(
            email: $donnees->email,
            password: $hache,
            pseudo: $donnees->pseudo,
            identifiant: $donnees->identifiant,
        );
        $em->persist($utilisateur);
        $em->flush();

        // TODO : envoyer le code de validation par email (service Mailer partagé).

        return $this->json($this->profilPublic($utilisateur), Response::HTTP_CREATED);
    }

    /** Permet à React de savoir qui est connecté à partir du jeton. */
    #[Route('/moi', name: 'api_moi', methods: ['GET'])]
    public function moi(#[CurrentUser] Utilisateur $utilisateur): JsonResponse
    {
        return $this->json($this->profilPublic($utilisateur));
    }

    /** Ne jamais renvoyer l'entité brute : elle contient le hash et le code de vérification. */
    private function profilPublic(Utilisateur $u): array
    {
        return [
            'id' => $u->getId(),
            'identifiant' => $u->getIdentifiant(),
            'email' => $u->getEmail(),
            'pseudo' => $u->getPseudo(),
            'roles' => $u->getRoles(),
            'emailEstVerifie' => $u->getEmailEstVerifie(),
        ];
    }
}
