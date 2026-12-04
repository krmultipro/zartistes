<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Oeuvre\Entity\Oeuvre;
use App\Prestation\Entity\Prestation;
use App\Profil\Entity\ProfilArtiste;
use App\Transaction\Entity\Paiement;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final class PersonasFixtures extends Fixture
{
    public function __construct(
        private readonly PasswordHasherFactoryInterface $hacheurs,
        #[Autowire('%env(default::ZARTIST_STRIPE_CONNECT_TEST_ID)%')]
        private readonly ?string $compteStripeTest,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $hache = $this->hacheurs->getPasswordHasher(Utilisateur::class)->hash(UtilisateurFixtures::MOT_DE_PASSE);
        $this->compte($manager, $hache, 'client1', 'Léa');
        $noe = $this->compte($manager, $hache, 'client2', 'Noé');
        $maya = $this->compte($manager, $hache, 'artiste1', 'Maya', ['ROLE_ARTISTE']);
        $yanis = $this->compte($manager, $hache, 'artiste2', 'Yanis', ['ROLE_ARTISTE']);
        $ines = $this->compte($manager, $hache, 'artiste3', 'Inès', ['ROLE_ARTISTE']);

        $portrait = $this->prestation($manager, $maya, 'Portrait au crayon', 2, true,
            $this->compteStripeTest ?: 'acct_fixture_maya');
        $this->prestation($manager, $yanis, 'Illustration numérique', 2, false);
        $this->prestation($manager, $ines, 'Croquis personnalisé', 0, true);

        $commande = new Commande($portrait, $noe, 'Un portrait au crayon pour mon anniversaire.', prixIndicatif: $portrait->getPrixBase());
        $commande->proposerTarif('20.00', 'Portrait au crayon sur fond blanc.', $commande->getDateDemande()->modify('+7 days'));
        $datePaiement = Clock::get()->now();
        $paiement = new Paiement($commande);
        $paiement->confirmer('pi_fixture_portrait_noe', '20.00', $datePaiement);
        $commande->confirmerPaiement($datePaiement);
        $commande->demarrer();
        $commande->livrer();
        $livrable = new Oeuvre($maya, 'https://example.test/portrait-noe.png', 'lien', 'Portrait de Noé',
            'Portrait au crayon livré à Noé.', 'dessin', commande: $commande);
        $commande->valider();

        $manager->persist($commande);
        $manager->persist($paiement);
        $manager->persist($livrable);
        $manager->flush();
    }

    /** @param list<string> $roles */
    private function compte(ObjectManager $manager, string $hache, string $identifiant, string $pseudo, array $roles = []): Utilisateur
    {
        $utilisateur = new Utilisateur(
            email: $identifiant.'@example.test',
            motDePasse: $hache,
            pseudo: $pseudo,
            identifiant: $identifiant,
            roles: $roles,
            emailEstVerifie: true,
        );
        $manager->persist($utilisateur);

        return $utilisateur;
    }

    private function prestation(
        ObjectManager $manager,
        Utilisateur $artiste,
        string $titre,
        int $places,
        bool $accepteDemandesExternes,
        ?string $compteStripe = null,
    ): Prestation {
        $manager->persist(new ProfilArtiste($artiste, 'dessin', $accepteDemandesExternes, $compteStripe));
        $prestation = new Prestation(
            artiste: $artiste,
            titre: $titre,
            estActif: true,
            description: $titre.' sur commande.',
            domaine: 'dessin',
            conditions: 'Livraison au format numérique.',
            prixBase: '20.00',
            placesDisponible: $places,
        );
        $manager->persist($prestation);

        return $prestation;
    }
}
