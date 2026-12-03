<?php

declare(strict_types=1);

namespace App\Moderation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Service\GestionRoles;
use App\Moderation\Dto\TraitementDemandeDto;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Profil\Service\CreerProfilArtiste;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/demandes-acces/{id}/traitement (admin) : accepte ou refuse une demande.
 *
 * Acceptation : statut ACCEPTEE + message, ROLE_ARTISTE ajouté, ProfilArtiste créé avec le domaine choisi.
 * Refus       : statut REFUSEE + motif. L'utilisateur peut refaire une demande (CDC §4).
 * Tout est enregistré en une seule transaction (un seul flush) : jamais de rôle sans profil, ou l'inverse.
 *
 * @implements ProcessorInterface<TraitementDemandeDto, DemandeAccesArtiste>
 */
final class TraiterDemandeAccesProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GestionRoles $roles,
        private readonly CreerProfilArtiste $profils,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DemandeAccesArtiste
    {
        \assert($data instanceof TraitementDemandeDto);

        $demande = $this->em->find(DemandeAccesArtiste::class, $uriVariables['id'] ?? 0);
        if (!$demande instanceof DemandeAccesArtiste) {
            throw new NotFoundHttpException('Demande introuvable.');
        }

        if (!$demande->estEnAttente()) {
            throw new ConflictHttpException('Cette demande a déjà été traitée.');
        }

        if ($data->decision === 'ACCEPTEE') {
            $demande->accepter($data->message);
            $utilisateur = $demande->getUtilisateur();
            $this->roles->ajouterRole($utilisateur, 'ROLE_ARTISTE');
            $this->profils->pourUtilisateur($utilisateur, (string) $data->domaine);
        } else {
            $demande->refuser($data->message);
        }

        // TODO (notifications) : envoyer le message à l'utilisateur par email / notification.
        // TODO (CDC §4) : supprimer les justificatifs après traitement, sous réserve des obligations légales.

        $this->em->flush();

        return $demande;
    }
}
