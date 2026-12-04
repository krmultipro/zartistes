<?php

declare(strict_types=1);

namespace App\Tests\Authentification;

use App\Authentification\Entity\Utilisateur;
use App\Tests\ZartistApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inscription, connexion et accès à /api/moi (module Authentification).
 */
final class InscriptionConnexionTest extends ZartistApiTestCase
{
    public function testUneInscriptionValideCreeUnCompteAvecUnMotDePasseHache(): void
    {
        $identifiant = 'nouveau-'.bin2hex(random_bytes(4));
        $reponse = $this->requete('POST', '/api/inscription', [
            'email' => $identifiant.'@example.test',
            'motDePasse' => self::MOT_DE_PASSE,
            'identifiant' => $identifiant,
            'pseudo' => 'Nouveau',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(['ROLE_USER'], $reponse['roles']);
        // Confidentialité : ni le mot de passe ni son hash ne sortent de l'API.
        self::assertArrayNotHasKey('password', $reponse);
        self::assertArrayNotHasKey('motDePasse', $reponse);

        $compte = $this->em->getRepository(Utilisateur::class)->findOneBy(['identifiant' => $identifiant]);
        self::assertNotSame(self::MOT_DE_PASSE, $compte->getPassword());
        self::assertTrue(password_verify(self::MOT_DE_PASSE, (string) $compte->getPassword()));
    }

    public function testOnNePeutPasChoisirSonRoleALInscription(): void
    {
        // Sécurité (« mass assignment ») : le champ roles n'existe pas dans InscriptionDto, il est ignoré.
        $identifiant = 'pirate-'.bin2hex(random_bytes(4));
        $reponse = $this->requete('POST', '/api/inscription', [
            'email' => $identifiant.'@example.test',
            'motDePasse' => self::MOT_DE_PASSE,
            'identifiant' => $identifiant,
            'roles' => ['ROLE_ADMIN'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(['ROLE_USER'], $reponse['roles']);
    }

    public function testDesDonneesInvalidesSontRefuseesChampParChamp(): void
    {
        $reponse = $this->requete('POST', '/api/inscription', [
            'email' => 'pas-un-email',
            'motDePasse' => 'court',
            'identifiant' => 'a b',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEqualsCanonicalizing(['email', 'motDePasse', 'identifiant'], $this->champsEnErreur($reponse));
    }

    public function testUnMotDePasseAssezLongMaisFaibleEstRefuse(): void
    {
        $identifiant = 'faible-'.bin2hex(random_bytes(4));
        // 13 caractères (la longueur minimale est respectée) mais seulement minuscules et chiffres.
        $reponse = $this->requete('POST', '/api/inscription', [
            'email' => $identifiant.'@example.test',
            'motDePasse' => 'motdepasse123',
            'identifiant' => $identifiant,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['motDePasse'], $this->champsEnErreur($reponse));
        self::assertStringContainsString('trop faible', $reponse['violations'][0]['message']);
    }

    public function testUnEmailOuUnIdentifiantDejaUtiliseEstRefuse(): void
    {
        $existant = $this->creerCompte();
        $reponse = $this->requete('POST', '/api/inscription', [
            'email' => $existant->getEmail(),
            'motDePasse' => self::MOT_DE_PASSE,
            'identifiant' => $existant->getIdentifiant(),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEqualsCanonicalizing(['email', 'identifiant'], $this->champsEnErreur($reponse));
    }

    public function testLaConnexionRenvoieUnJetonQuiDonneAccesAuProfil(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        $moi = $this->requete('GET', '/api/moi', jeton: $jeton);
        self::assertResponseIsSuccessful();
        self::assertSame($compte->getEmail(), $moi['email']);
    }

    public function testUnMauvaisMotDePasseEtUnEmailInconnuDonnentLeMemeMessage(): void
    {
        // Sécurité : le même message empêche de deviner quels emails sont inscrits (énumération de comptes).
        $compte = $this->creerCompte();

        $mauvaisMotDePasse = $this->tenterConnexion((string) $compte->getEmail(), 'mauvais-mot-de-passe');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $emailInconnu = $this->tenterConnexion('inconnu-'.bin2hex(random_bytes(4)).'@example.test', 'peu-importe');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        self::assertSame($mauvaisMotDePasse['message'], $emailInconnu['message']);
    }

    public function testLaConnexionEstBloqueeApresCinqEchecsMemeAvecLeBonMotDePasse(): void
    {
        // Sécurité (CDC §6.3) : protection contre la force brute (login_throttling).
        $compte = $this->creerCompte();
        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->tenterConnexion((string) $compte->getEmail(), 'mauvais-'.$essai);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        }

        $reponse = $this->tenterConnexion((string) $compte->getEmail(), self::MOT_DE_PASSE);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertArrayNotHasKey('token', $reponse);
        self::assertStringContainsString('tentatives', $reponse['message']);
    }

    public function testLesRoutesPriveesRefusentLesRequetesSansJetonOuAvecUnJetonFalsifie(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        $this->requete('GET', '/api/moi');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // Jeton modifié (dernier caractère de la signature changé) : signature invalide.
        $falsifie = substr($jeton, 0, -1).(str_ends_with($jeton, 'A') ? 'B' : 'A');
        $this->requete('GET', '/api/moi', jeton: $falsifie);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
