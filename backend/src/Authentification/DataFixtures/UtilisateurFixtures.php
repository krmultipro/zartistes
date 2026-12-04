<?php

declare(strict_types=1);

namespace App\Authentification\DataFixtures;

use App\Authentification\Entity\Utilisateur;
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

        $manager->flush();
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
