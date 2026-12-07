<?php

declare(strict_types=1);

namespace App\Tests\Moderation;

use App\Profil\Entity\ProfilArtiste;
use App\Tests\ZartistApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demande d'accès au rôle artiste et traitement par un administrateur.
 */
final class DemandeAccesArtisteTest extends ZartistApiTestCase
{
    private function demandeValide(): array
    {
        return [
            'message' => 'Illustratrice installée à Saint-Denis depuis cinq ans.',
            'portfolio' => 'https://portfolio.exemple.re/moi',
            'siret' => '73282932000074',   // SIRET au format valide (clé de Luhn correcte)
        ];
    }

    /** @return array{0: int, 1: string} [id de la demande, jeton du demandeur] */
    private function creerDemande(): array
    {
        $client = $this->creerCompte();
        $jeton = $this->connecter($client);
        $reponse = $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('EN_ATTENTE', $reponse['statut']);

        return [$reponse['id'], $jeton];
    }

    public function testUnClientNePeutAvoirQuUneDemandeEnAttente(): void
    {
        [, $jeton] = $this->creerDemande();

        $reponse = $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jeton);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringContainsString('déjà une demande en attente', $reponse['detail']);
    }

    public function testUneDemandeSansSiretNiJustificatifEstRefusee(): void
    {
        $jeton = $this->connecter($this->creerCompte());
        $demande = $this->demandeValide();
        unset($demande['siret']);

        $reponse = $this->requete('POST', '/api/demandes-acces', $demande, $jeton);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('SIRET ou un justificatif', $reponse['violations'][0]['message']);
    }

    public function testSeulUnAdministrateurVoitEtTraiteLesDemandes(): void
    {
        [$id, $jetonClient] = $this->creerDemande();

        $this->requete('GET', '/api/demandes-acces', jeton: $jetonClient);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'ACCEPTEE', 'message' => 'Je m\'accepte moi-même.', 'domaine' => 'dessin',
        ], $jetonClient);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Un autre utilisateur (ni admin ni auteur) ne voit pas le détail.
        $this->requete('GET', "/api/demandes-acces/$id", jeton: $this->connecter($this->creerCompte()));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $liste = $this->requete('GET', '/api/demandes-acces?statut=EN_ATTENTE', jeton: $this->connecter($this->creerCompte(['ROLE_ADMIN'])));
        self::assertResponseIsSuccessful();
        self::assertContains($id, array_column($liste, 'id'));
    }

    public function testLAcceptationDonneLeRoleArtisteEtCreeLeProfilAvecLeDomaine(): void
    {
        [$id, $jetonClient] = $this->creerDemande();
        $jetonAdmin = $this->connecter($this->creerCompte(['ROLE_ADMIN']));

        $reponse = $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'ACCEPTEE', 'message' => 'Bienvenue sur Zartist !', 'domaine' => 'dessin',
        ], $jetonAdmin);

        self::assertResponseIsSuccessful();
        self::assertSame('ACCEPTEE', $reponse['statut']);
        self::assertSame('Bienvenue sur Zartist !', $reponse['messageAdmin']);
        // Demande acceptée : le SIRET (donnée publique) est conservé, le justificatif effacé.
        self::assertSame('73282932000074', $reponse['siret']);
        self::assertNull($reponse['justificatif'] ?? null);

        // Le rôle est effectif tout de suite, avec le jeton obtenu AVANT l'acceptation.
        $moi = $this->requete('GET', '/api/moi', jeton: $jetonClient);
        self::assertContains('ROLE_ARTISTE', $moi['roles']);

        $profil = $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $moi['id']]);
        self::assertSame('dessin', $profil->getDomaine());
    }

    public function testUneDemandeDejaTraiteeNePeutPasEtreRetraitee(): void
    {
        [$id] = $this->creerDemande();
        $jetonAdmin = $this->connecter($this->creerCompte(['ROLE_ADMIN']));

        $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'REFUSEE', 'message' => 'Portfolio insuffisant.',
        ], $jetonAdmin);
        self::assertResponseIsSuccessful();

        $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'ACCEPTEE', 'message' => 'Finalement oui.', 'domaine' => 'dessin',
        ], $jetonAdmin);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testApresUnRefusLeMotifEstVisibleEtUneNouvelleDemandeEstPossible(): void
    {
        [$id, $jetonClient] = $this->creerDemande();
        $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'REFUSEE', 'message' => 'Portfolio insuffisant.',
        ], $this->connecter($this->creerCompte(['ROLE_ADMIN'])));

        $mesDemandes = $this->requete('GET', '/api/moi/demandes-acces', jeton: $jetonClient);
        self::assertSame('REFUSEE', $mesDemandes[0]['statut']);
        self::assertSame('Portfolio insuffisant.', $mesDemandes[0]['messageAdmin']);
        // Demande refusée : le SIRET n'est plus conservé (RGPD, limitation de la conservation).
        self::assertNull($mesDemandes[0]['siret'] ?? null);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM demande_acces_artiste WHERE id = ? AND siret IS NOT NULL',
            [$id],
        ));

        $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jetonClient);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testAccepterSansDomaineOuAvecUnDomaineInconnuEstRefuse(): void
    {
        [$id] = $this->creerDemande();
        $jetonAdmin = $this->connecter($this->creerCompte(['ROLE_ADMIN']));

        foreach ([null, 'cuisine'] as $domaine) {
            $reponse = $this->requete('POST', "/api/demandes-acces/$id/traitement", array_filter([
                'decision' => 'ACCEPTEE', 'message' => 'Bienvenue', 'domaine' => $domaine,
            ]), $jetonAdmin);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            self::assertSame(['domaine'], $this->champsEnErreur($reponse));
        }
    }

    public function testDesDemandesSuspenduesBloquentUneNouvelleDemande(): void
    {
        $client = $this->creerCompte();
        $this->sanctionner($client, 'SUSPENSION_DEMANDES', '2030-01-15 06:00:00 UTC');

        $reponse = $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $this->connecter($client));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        // Date affichée à l'heure de La Réunion (6 h UTC = 10 h).
        self::assertStringContainsString('suspendues jusqu\'au 15/01/2030 à 10:00', $reponse['detail']);
    }
}
