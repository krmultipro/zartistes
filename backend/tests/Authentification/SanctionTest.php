<?php

declare(strict_types=1);

namespace App\Tests\Authentification;

use App\Tests\ZartistApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocage des comptes sanctionnés par UtilisateurChecker (à la connexion et à chaque requête).
 */
final class SanctionTest extends ZartistApiTestCase
{
    public function testUnCompteBanniNePeutPasSeConnecterEtVoitLeMotif(): void
    {
        $compte = $this->creerCompte();
        $this->sanctionner($compte, 'BANNISSEMENT');

        $reponse = $this->tenterConnexion((string) $compte->getEmail(), self::MOT_DE_PASSE);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertArrayNotHasKey('token', $reponse);
        self::assertStringContainsString('banni', $reponse['message']);
        self::assertStringContainsString('Sanction de test.', $reponse['message']);
    }

    public function testUnJetonObtenuAvantUneSuspensionDevientInutilisable(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);
        $this->requete('GET', '/api/moi', jeton: $jeton);
        self::assertResponseIsSuccessful();

        $this->sanctionner($compte, 'SUSPENSION', '+1 day');

        $reponse = $this->requete('GET', '/api/moi', jeton: $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringContainsString('suspendu', $reponse['message']);
    }

    public function testLaFinDeSuspensionEstAfficheeALHeureDeLaReunion(): void
    {
        $compte = $this->creerCompte();
        // Enregistrée en UTC (heure universelle) : 6 h UTC = 10 h à La Réunion (UTC+4).
        $this->sanctionner($compte, 'SUSPENSION', '2030-01-15 06:00:00 UTC');

        $reponse = $this->tenterConnexion((string) $compte->getEmail(), self::MOT_DE_PASSE);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringContainsString('suspendu jusqu\'au 15/01/2030 à 10:00', $reponse['message']);
    }

    public function testUnAvertissementOuUneSuspensionTermineeNeBloquentPas(): void
    {
        $compte = $this->creerCompte();
        $this->sanctionner($compte, 'AVERTISSEMENT');
        $this->sanctionner($compte, 'SUSPENSION', '-1 day');
        $this->sanctionner($compte, 'SUSPENSION_DEMANDES', '+30 days');

        $this->connecter($compte);
        self::assertResponseIsSuccessful();
    }
}
