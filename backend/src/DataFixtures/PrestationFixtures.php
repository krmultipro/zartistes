<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Authentification\Entity\Utilisateur;
use App\Prestation\Entity\ChampSupplementaire;
use App\Prestation\Entity\Prestation;
use App\Prestation\Enum\TypeChampSupplementaire;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class PrestationFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $email = 'artiste.portrait@example.test';
        $artiste = $manager->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
        if ($artiste === null) {
            $artiste = new Utilisateur(
                email: $email,
                motDePasse: password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                pseudo: 'Atelier démo',
                identifiant: 'atelier-demo-portrait',
                roles: ['ROLE_ARTISTE'],
            );
            $manager->persist($artiste);
        } elseif ($manager->getRepository(Prestation::class)->findOneBy(['artiste' => $artiste, 'titre' => 'Portrait']) !== null) {
            // La fixture a déjà été chargée avec --append.
            return;
        }

        $portrait = new Prestation(
            artiste: $artiste,
            titre: 'Portrait',
            estActif: true,
            description: 'Un portrait numérique personnalisé.',
            domaine: 'Illustration',
            conditions: 'Livraison au format numérique.',
            prixBase: '20.00',
        );
        $style = new ChampSupplementaire(
            prestation: $portrait,
            categorie: 'Quel style ?',
            type: TypeChampSupplementaire::CHOIX_UNIQUE,
            estObligatoire: true,
            options: [
                ['code' => 'manga', 'libelle' => 'Manga'],
                ['code' => 'realiste', 'libelle' => 'Réaliste'],
            ],
        );

        $manager->persist($portrait);
        $manager->persist($style);
        $manager->flush();
    }
}
