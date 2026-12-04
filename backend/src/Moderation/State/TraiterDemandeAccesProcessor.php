<?php

declare(strict_types=1);

namespace App\Moderation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Service\GestionRoles;
use App\Moderation\Dto\TraitementDemandeDto;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Profil\Service\CreerProfilArtiste;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/demandes-acces/{id}/traitement (admin) : accepte ou refuse une demande.
 *
 * Acceptation : statut ACCEPTEE + message, ROLE_ARTISTE ajouté, ProfilArtiste créé avec le domaine choisi.
 * Refus       : statut REFUSEE + motif. L'utilisateur peut refaire une demande (CDC §4).
 *
 * Accès simultanés : deux administrateurs peuvent traiter la même demande au même moment.
 * Sans protection, les deux lisent « EN_ATTENTE », les deux passent la vérification, et la seconde
 * décision écrase la première (ex. : acceptée puis refusée, mais le rôle artiste reste donné).
 * Solution : verrou pessimiste. La demande est lue avec SELECT … FOR UPDATE dans une transaction :
 * le second administrateur attend que le premier ait terminé (COMMIT), puis lit le statut à jour
 * et reçoit 409 « déjà traitée ».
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

        // Un verrou n'existe qu'à l'intérieur d'une transaction : il est libéré au COMMIT ou au ROLLBACK.
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();

        try {
            // PESSIMISTIC_WRITE = « SELECT … FOR UPDATE » : la ligne est réservée jusqu'à la fin de la transaction.
            $demande = $this->em->find(DemandeAccesArtiste::class, $uriVariables['id'] ?? 0, LockMode::PESSIMISTIC_WRITE);
            if (!$demande instanceof DemandeAccesArtiste) {
                throw new NotFoundHttpException('Demande introuvable.');
            }

            // Lu APRÈS avoir obtenu le verrou : c'est forcément la valeur à jour.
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

            // Tout est enregistré ensemble : jamais de rôle sans profil, ou l'inverse.
            $this->em->flush();
            $connexion->commit();   // libère le verrou
        } catch (\Throwable $erreur) {
            $connexion->rollBack(); // annule tout et libère le verrou
            throw $erreur;
        }

        return $demande;
    }
}
