<?php

declare(strict_types=1);

namespace App\Tests\Unitaire;

use App\Authentification\Entity\Utilisateur;
use App\Authentification\Service\GestionRoles;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Enum\StatutAcces;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires : règles métier testées sans base de données ni noyau Symfony.
 */
final class RolesEtDemandesTest extends TestCase
{
    private function utilisateur(array $roles = []): Utilisateur
    {
        return new Utilisateur(
            email: 'unitaire@example.test',
            motDePasse: password_hash('x', PASSWORD_DEFAULT),
            identifiant: 'unitaire',
            roles: $roles,
        );
    }

    public function testUnUtilisateurAToujoursLeRoleUserSansDoublon(): void
    {
        self::assertSame(['ROLE_USER'], array_values($this->utilisateur()->getRoles()));
        self::assertEqualsCanonicalizing(
            ['ROLE_ARTISTE', 'ROLE_USER'],
            $this->utilisateur(['ROLE_ARTISTE', 'ROLE_USER'])->getRoles(),
        );
    }

    public function testUnCompteNePeutPasEtreCreeAvecUnMotDePasseEnClair(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Utilisateur(email: 'clair@example.test', motDePasse: 'motdepasse123', identifiant: 'clair');
    }

    public function testAjouterUnRoleNeStockeNiRoleUserNiDoublon(): void
    {
        $utilisateur = $this->utilisateur();
        $gestion = new GestionRoles();

        $gestion->ajouterRole($utilisateur, 'ROLE_ARTISTE');
        $gestion->ajouterRole($utilisateur, 'ROLE_ARTISTE');

        // La propriété stockée ne contient que ROLE_ARTISTE ; getRoles() ajoute ROLE_USER.
        $stockes = (new \ReflectionProperty(Utilisateur::class, 'roles'))->getValue($utilisateur);
        self::assertSame(['ROLE_ARTISTE'], $stockes);
    }

    public function testUneDemandeTraiteeEnregistreLaDecisionEtNePeutPlusChanger(): void
    {
        $demande = new DemandeAccesArtiste($this->utilisateur(), 'Présentation', 'https://portfolio.exemple.re');
        self::assertTrue($demande->estEnAttente());

        $demande->refuser('Portfolio insuffisant.');

        self::assertSame(StatutAcces::REFUSEE, $demande->getStatut());
        self::assertSame('Portfolio insuffisant.', $demande->getMessageAdmin());
        self::assertNotNull($demande->getDateTraitement());

        $this->expectException(\LogicException::class);
        $demande->accepter('Finalement oui.');
    }

    public function testLesPiecesJustificativesSontEffaceesApresLeTraitement(): void
    {
        // CDC §4 + RGPD (limitation de la conservation) : les pièces ne servent qu'à décider.
        $nouvelleDemande = fn (): DemandeAccesArtiste => new DemandeAccesArtiste(
            $this->utilisateur(),
            'Présentation',
            'https://portfolio.exemple.re',
            siret: '73282932000074',
            justificatif: 'https://stockage.exemple.re/domicile.pdf',
        );

        // Acceptée : le justificatif est effacé, le SIRET (donnée publique) est conservé.
        $acceptee = $nouvelleDemande();
        $acceptee->accepter('Bienvenue');
        self::assertNull($acceptee->getJustificatif());
        self::assertSame('73282932000074', $acceptee->getSiret());

        // Refusée : plus aucune pièce n'est conservée.
        $refusee = $nouvelleDemande();
        $refusee->refuser('Portfolio insuffisant.');
        self::assertNull($refusee->getJustificatif());
        self::assertNull($refusee->getSiret());
    }
}
