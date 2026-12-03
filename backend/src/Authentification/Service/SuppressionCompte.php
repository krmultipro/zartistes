<?php

declare(strict_types=1);

namespace App\Authentification\Service;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Profil\Entity\ProfilArtiste;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Suppression d'un compte à la demande de l'utilisateur (RGPD, article 17 : droit à l'effacement).
 *
 * On ANONYMISE au lieu de faire un DELETE :
 *  - la ligne « utilisateur » est référencée par les commandes, messages, avis, signalements, œuvres…
 *    La supprimer casserait ces données, dont certaines doivent être conservées (comptabilité des
 *    commandes : 10 ans, article L123-22 du Code de commerce) ;
 *  - une fois anonymisée, la ligne ne permet plus d'identifier la personne : ce n'est plus une
 *    donnée personnelle au sens du RGPD. Les commandes restent cohérentes, liées à « Compte supprimé ».
 *
 * Ce qui est effacé :
 *  1. les données du compte (email, identifiant, pseudo, description, photos, réseaux, statut, rôles) ;
 *  2. les demandes d'accès artiste (message, SIRET, justificatif, portfolio) ;
 *  3. les abonnements (dans les deux sens) et les favoris ;
 *  4. côté profil artiste : plus de disponibilité affichée ni de commandes externes.
 * Le tout dans UNE transaction : soit tout est effacé, soit rien.
 */
final class SuppressionCompte
{
    /** « .invalid » est un domaine réservé (RFC 2606) : il ne peut appartenir à personne. */
    public const DOMAINE_COMPTE_SUPPRIME = 'zartist.invalid';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hacheur,
    ) {
    }

    public function anonymiser(Utilisateur $utilisateur): void
    {
        $id = $utilisateur->getId();
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();

        try {
            // 1. Le compte. L'email change : le jeton JWT, qui contient l'ancien email, ne correspond plus
            //    à aucun compte → toutes les sessions sont coupées immédiatement (401).
            //    Le mot de passe est remplacé par le hash d'une valeur aléatoire que personne ne connaît.
            //    Le « é » est refusé par la validation de l'identifiant et de l'email (inscription, profil) :
            //    personne ne peut avoir pris ces valeurs avant nous, donc pas de conflit d'unicité.
            $utilisateur->anonymiser(
                email: 'supprimé-'.$id.'@'.self::DOMAINE_COMPTE_SUPPRIME,
                identifiant: 'supprimé-'.$id,
                motDePasseInutilisable: $this->hacheur->hashPassword($utilisateur, bin2hex(random_bytes(32))),
            );

            // 2. Demandes d'accès artiste : elles contiennent SIRET et justificatifs (données sensibles).
            $this->em->createQueryBuilder()
                ->delete(DemandeAccesArtiste::class, 'd')
                ->where('d.utilisateur = :utilisateur')
                ->setParameter('utilisateur', $utilisateur)
                ->getQuery()
                ->execute();

            // 3. Liens personnels, dans les tables de jointure (pas d'entité Doctrine pour elles).
            $connexion->executeStatement(
                'DELETE FROM utilisateur_abonnement WHERE abonne_id = :id OR utilisateur_suivi_id = :id',
                ['id' => $id],
            );
            $connexion->executeStatement('DELETE FROM utilisateur_favori WHERE utilisateur_id = :id', ['id' => $id]);

            // 4. Profil artiste : conservé (lié aux œuvres et commandes) mais plus de commande possible.
            $profil = $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $utilisateur]);
            if ($profil instanceof ProfilArtiste) {
                $profil->setAccepteCommandeExterne(false)->setDisponibilite(null);
            }

            $this->em->flush();
            $connexion->commit();
        } catch (\Throwable $erreur) {
            $connexion->rollBack();
            throw $erreur;
        }
    }
}
