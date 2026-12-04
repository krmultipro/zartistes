<?php

declare(strict_types=1);

namespace App\Tests\Profil;

use App\Profil\Entity\ProfilArtiste;
use App\Tests\ZartistApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modification de son profil (PATCH /api/moi), profil public et profil artiste.
 */
final class ProfilTest extends ZartistApiTestCase
{
    public function testUnUtilisateurModifieSonProfilEtLesChampsSensiblesSontIgnores(): void
    {
        $compte = $this->creerCompte();
        $emailInitial = $compte->getEmail();
        $jeton = $this->connecter($compte);

        $reponse = $this->requete('PATCH', '/api/moi', [
            'pseudo' => 'Nouveau pseudo',
            'statut' => 'Disponible',
            'photoProfil' => 'https://exemple.re/photo.png',
            // Champs hors liste blanche (groupe utilisateur:modifier) : doivent être ignorés.
            'email' => 'pirate@example.test',
            'roles' => ['ROLE_ADMIN'],
            'password' => 'nouveau',
        ], $jeton);

        self::assertResponseIsSuccessful();
        self::assertSame('Nouveau pseudo', $reponse['pseudo']);
        self::assertSame('Disponible', $reponse['statut']);

        $enBase = $this->relire($compte);
        self::assertSame($emailInitial, $enBase->getEmail());
        self::assertSame(['ROLE_USER'], $enBase->getRoles());
        self::assertTrue(password_verify(self::MOT_DE_PASSE, (string) $enBase->getPassword()));
    }

    public function testDesValeursInvalidesNeSontPasEnregistrees(): void
    {
        $autre = $this->creerCompte();
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        $reponse = $this->requete('PATCH', '/api/moi', [
            'identifiant' => $autre->getIdentifiant(),   // déjà pris
            'photoProfil' => 'http://non-securise.re/x.png',  // https obligatoire
        ], $jeton);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEqualsCanonicalizing(['identifiant', 'photoProfil'], $this->champsEnErreur($reponse));
        self::assertSame($compte->getIdentifiant(), $this->relire($compte)->getIdentifiant());
    }

    public function testLeProfilPublicNExposePasLesDonneesPersonnelles(): void
    {
        $compte = $this->creerCompte(['ROLE_ADMIN']);

        $reponse = $this->requete('GET', '/api/utilisateurs/'.$compte->getId());

        self::assertResponseIsSuccessful();
        self::assertSame($compte->getIdentifiant(), $reponse['identifiant']);
        foreach (['email', 'roles', 'password', 'emailEstVerifie'] as $champPrive) {
            self::assertArrayNotHasKey($champPrive, $reponse);
        }
        self::assertFalse($reponse['artiste']);
    }

    public function testUnArtisteModifieSonProfilArtisteMaisPasSonDomaine(): void
    {
        $artiste = $this->creerCompte(['ROLE_ARTISTE']);
        $this->em->persist(new ProfilArtiste($artiste, 'dessin'));
        $this->em->flush();
        $jeton = $this->connecter($artiste);

        $reponse = $this->requete('PATCH', '/api/moi/profil-artiste', [
            'disponibilite' => 'Commandes ouvertes',
            'accepteCommandeExterne' => true,
            'domaine' => 'musique',   // attribué par l'admin : ignoré
        ], $jeton);

        self::assertResponseIsSuccessful();
        self::assertSame('Commandes ouvertes', $reponse['disponibilite']);
        self::assertTrue($reponse['accepteCommandeExterne']);
        self::assertSame('dessin', $reponse['domaine']);

        // Le profil artiste public ne montre pas l'état du compte Stripe.
        $public = $this->requete('GET', '/api/utilisateurs/'.$artiste->getId().'/profil-artiste');
        self::assertResponseIsSuccessful();
        self::assertSame('Commandes ouvertes', $public['disponibilite']);
        self::assertArrayNotHasKey('stripeConnecte', $public);
    }

    public function testUnClientNAPasAccesAuProfilArtiste(): void
    {
        $client = $this->creerCompte();
        $jeton = $this->connecter($client);

        $this->requete('PATCH', '/api/moi/profil-artiste', ['accepteCommandeExterne' => true], $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->requete('GET', '/api/utilisateurs/'.$client->getId().'/profil-artiste');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
