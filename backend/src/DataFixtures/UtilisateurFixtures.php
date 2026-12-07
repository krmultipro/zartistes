<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Entity\ModStatus;
use App\Profil\Entity\ProfilArtiste;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Comptes de test (environnement dev uniquement).
 *
 *   docker compose exec php php bin/console doctrine:fixtures:load
 *   ⚠ vide la base avant de la remplir (ajouter --append pour conserver les données existantes).
 *
 * Tous les comptes ont le mot de passe : motdepasse123
 *
 * Les autres modules peuvent réutiliser ces comptes via les références :
 *   $this->getReference(UtilisateurFixtures::ARTISTE, Utilisateur::class)
 */
final class UtilisateurFixtures extends Fixture
{
    public const MOT_DE_PASSE = 'motdepasse123';

    public const ADMIN = 'utilisateur-admin';
    public const ARTISTE = 'utilisateur-artiste';
    public const CLIENT = 'utilisateur-client';

    public function __construct(private readonly PasswordHasherFactoryInterface $hacheurs)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // Hachage calculé une seule fois : bcrypt est volontairement lent.
        $hache = $this->hacheurs->getPasswordHasher(Utilisateur::class)->hash(self::MOT_DE_PASSE);

        $admin = $this->creer($manager, $hache, 'admin@zartist.re', 'admin', 'Admin Zartist', ['ROLE_ADMIN']);
        $this->addReference(self::ADMIN, $admin);

        $artiste = $this->creer($manager, $hache, 'artiste@zartist.re', 'artiste', 'Artiste Test', ['ROLE_ARTISTE']);
        $artiste
            ->setDescription('Illustratrice réunionnaise, compte de démonstration.')
            ->setStatut('Disponible pour commandes');
        $manager->persist(
            (new ProfilArtiste($artiste, 'dessin', accepteCommandeExterne: true))
                ->setDisponibilite('Commandes ouvertes'),
        );
        $this->addReference(self::ARTISTE, $artiste);

        $client = $this->creer($manager, $hache, 'client@zartist.re', 'client', 'Client Test');
        $this->addReference(self::CLIENT, $client);

        // Comptes sanctionnés, pour tester le blocage de la connexion (UtilisateurChecker).
        $suspendu = $this->creer($manager, $hache, 'suspendu@zartist.re', 'suspendu', 'Compte suspendu');
        $manager->persist(new ModStatus($suspendu, 'SUSPENSION', 'Spam dans la messagerie.', new DateTimeImmutable('+7 days')));

        $banni = $this->creer($manager, $hache, 'banni@zartist.re', 'banni', 'Compte banni');
        $manager->persist(new ModStatus($banni, 'BANNISSEMENT', 'Tentative de fraude au paiement.'));

        // Un avertissement et une sanction terminée ne bloquent pas : ce compte doit pouvoir se connecter.
        $averti = $this->creer($manager, $hache, 'averti@zartist.re', 'averti', 'Compte averti');
        $manager->persist(new ModStatus($averti, 'AVERTISSEMENT', 'Langage inapproprié.'));
        $manager->persist(new ModStatus($averti, 'SUSPENSION', 'Ancienne suspension.', new DateTimeImmutable('-1 day')));

        $this->creerDemandesAcces($manager, $hache, $artiste);

        $manager->flush();
    }

    /**
     * Demandes d'accès au rôle artiste, une par cas du cahier des charges (CDC §4), pour tester l'écran
     * d'administration (liste, filtre ?statut=EN_ATTENTE, traitement) et le suivi « mes demandes ».
     * Les demandes traitées passent par accepter()/refuser() : comme en vrai, le justificatif est effacé
     * (et le SIRET d'une demande refusée).
     */
    private function creerDemandesAcces(ObjectManager $manager, string $hache, Utilisateur $artiste): void
    {
        // Acceptée : c'est ainsi que le compte « artiste » a obtenu son rôle. Le SIRET est conservé.
        $acceptee = new DemandeAccesArtiste(
            utilisateur: $artiste,
            message: 'Illustratrice installée à Saint-Pierre, je dessine des portraits et des affiches.',
            portfolio: 'https://portfolio.exemple.re/artiste',
            siret: '73282932000074',
            justificatif: 'https://stockage.exemple.re/justificatifs/artiste-domicile.pdf',
            dateDemande: new DateTimeImmutable('-30 days'),
        );
        $acceptee->accepter('Bienvenue sur Zartist ! Votre profil artiste est ouvert.');
        $manager->persist($acceptee);

        // En attente, avec un SIRET (artiste professionnel).
        $demandeur = $this->creer($manager, $hache, 'demandeur@zartist.re', 'demandeur', 'Photographe 974');
        $manager->persist(new DemandeAccesArtiste(
            utilisateur: $demandeur,
            message: 'Photographe de mariage à Saint-Paul, je souhaite proposer des séances photo.',
            portfolio: 'https://portfolio.exemple.re/photographe-974',
            siret: '44221193000015',
            dateDemande: new DateTimeImmutable('-2 days'),
        ));

        // En attente, sans SIRET mais avec un justificatif (étudiant à La Réunion).
        $etudiant = $this->creer($manager, $hache, 'etudiant@zartist.re', 'etudiant', 'Étudiant en graphisme');
        $manager->persist(new DemandeAccesArtiste(
            utilisateur: $etudiant,
            message: 'Étudiant en BTS graphisme au Tampon, je réalise des logos et des affiches.',
            portfolio: 'https://portfolio.exemple.re/etudiant-graphisme',
            justificatif: 'https://stockage.exemple.re/justificatifs/certificat-scolarite.pdf',
            dateDemande: new DateTimeImmutable('-1 day'),
        ));

        // Refusée : le motif est visible dans « mes demandes » et une nouvelle demande est possible.
        $refuse = $this->creer($manager, $hache, 'refuse@zartist.re', 'refuse', 'Candidat refusé');
        $refusee = new DemandeAccesArtiste(
            utilisateur: $refuse,
            message: 'Je débute le dessin et je voudrais vendre mes premiers croquis.',
            portfolio: 'https://portfolio.exemple.re/debutant',
            siret: '85214736900015',
            dateDemande: new DateTimeImmutable('-10 days'),
        );
        $refusee->refuser('Portfolio insuffisant : ajoutez au moins cinq œuvres récentes.');
        $manager->persist($refusee);

        // Refus répétés → demandes suspendues 30 jours (une nouvelle demande est bloquée avec 403).
        $insistant = $this->creer($manager, $hache, 'insistant@zartist.re', 'insistant', 'Candidat insistant');
        foreach (['-20 days', '-12 days'] as $date) {
            $demande = new DemandeAccesArtiste(
                utilisateur: $insistant,
                message: 'Je veux devenir artiste sur Zartist, voici mon travail.',
                portfolio: 'https://portfolio.exemple.re/insistant',
                justificatif: 'https://stockage.exemple.re/justificatifs/insistant.pdf',
                dateDemande: new DateTimeImmutable($date),
            );
            $demande->refuser('Le portfolio ne contient aucune œuvre.');
            $manager->persist($demande);
        }
        $manager->persist(new ModStatus(
            $insistant,
            'SUSPENSION_DEMANDES',
            'Demandes répétées sans portfolio.',
            new DateTimeImmutable('+30 days'),
        ));
    }

    /** @param list<string> $roles */
    private function creer(ObjectManager $manager, string $hache, string $email, string $identifiant, string $pseudo, array $roles = []): Utilisateur
    {
        $utilisateur = new Utilisateur(
            email: $email,
            motDePasse: $hache,
            pseudo: $pseudo,
            identifiant: $identifiant,
            roles: $roles,
        );
        $manager->persist($utilisateur);

        return $utilisateur;
    }
}
