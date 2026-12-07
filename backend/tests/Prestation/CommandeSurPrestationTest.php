<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Commande\Entity\Commande;

final class CommandeSurPrestationTest extends PrestationApiTestCase
{
    private string $artiste;
    private array $entetesClient;
    private string $url;
    private int $id;
    private array $format;
    private array $dedicace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artiste = $this->connecterCompte('ROLE_ARTISTE');
        $this->entetesClient = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->connecterCompte('ROLE_USER')];
        $this->url = $this->creerFiche($this->artiste, $this->ficheValide() + ['champsSupplementaires' => [
            ['categorie' => 'Formats', 'type' => 'choix_multiple', 'prixSupplementaire' => '20.00',
                'options' => [['code' => 'png', 'libelle' => 'PNG'], ['code' => 'pdf', 'libelle' => 'PDF']]],
            ['categorie' => 'Dédicace', 'type' => 'texte', 'prixSupplementaire' => '50.00'],
        ]]);
        $fiche = $this->lireJson();
        $this->id = $fiche['id'];
        $champs = array_column($fiche['champsSupplementaires'], null, 'categorie');
        $this->format = $champs['Formats'];
        $this->dedicace = $champs['Dédicace'];
    }

    private function demander(array $reponses = [], array $extras = []): void
    {
        $this->navigateur->jsonRequest('POST', '/api/commandes', [
            'prestationId' => $this->id, 'descriptionDemande' => 'Un portrait.', 'reponsesForm' => $reponses,
        ] + $extras, $this->entetesClient);
    }

    private function modifier(array $champs): void
    {
        $this->navigateur->jsonRequest('PATCH', $this->url, $champs, [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->artiste, 'CONTENT_TYPE' => 'application/merge-patch+json',
        ]);
    }

    private function relire(int $id): array
    {
        $this->em->clear();
        $this->navigateur->jsonRequest('GET', '/api/commandes/'.$id, [], $this->entetesClient);
        self::assertResponseStatusCodeSame(200);

        return $this->lireJson();
    }

    public function testSrv10LeServeurIgnoreLePrixEnvoyeEtCompteChaqueSupplementUneFois(): void
    {
        $this->demander([$this->format['id'] => ['png', 'pdf'], $this->dedicace['id'] => 'Pour Léa'], ['prixIndicatif' => '0.01']);
        self::assertResponseStatusCodeSame(201);
        $commande = $this->lireJson();
        self::assertSame('170.00', $commande['prixIndicatif']);
        self::assertNull($commande['prixPropose'] ?? null);
        self::assertSame('170.00', $this->relire($commande['id'])['prixIndicatif']);

        $this->demander([$this->format['id'] => ['pdf'], $this->dedicace['id'] => ' ']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('120.00', $this->lireJson()['prixIndicatif']);
    }

    public function testSrv12DepublierRefuseLaNouvelleDemandeEtPreserveLaPremiere(): void
    {
        $this->demander([$this->dedicace['id'] => 'Pour Léa']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->lireJson()['id'];
        $avant = $this->relire($id);
        $this->modifier(['estActif' => false]);
        self::assertResponseStatusCodeSame(200);
        $this->demander();
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->em->getRepository(Commande::class)->count(['prestation' => $this->id]));
        self::assertSame($avant, $this->relire($id));
    }

    public function testSrv13ModifierLeFormulairePreserveLesAnciennesReponsesEtLePrix(): void
    {
        $reponses = [$this->format['id'] => ['png'], $this->dedicace['id'] => 'Pour Léa'];
        $this->demander($reponses);
        self::assertResponseStatusCodeSame(201);
        $id = $this->lireJson()['id'];
        $format = $this->format;
        $format['options'] = [['code' => 'svg', 'libelle' => 'Vectoriel']];
        $format['prixSupplementaire'] = '8.25';
        $this->modifier(['champsSupplementaires' => [$format, ['categorie' => 'Note', 'type' => 'texte']]]);
        self::assertResponseStatusCodeSame(200);
        $this->consulterSansCompte($this->url);
        self::assertResponseStatusCodeSame(200);
        $champs = array_column($this->lireJson()['champsSupplementaires'], null, 'categorie');
        self::assertCount(2, $champs);
        self::assertSame($format['id'], $champs['Formats']['id']);
        self::assertSame($format['options'], $champs['Formats']['options']);
        self::assertArrayHasKey('Note', $champs);
        $ancienne = $this->relire($id);
        $reponsesRelues = $ancienne['reponsesForm'];
        ksort($reponses);
        ksort($reponsesRelues);
        self::assertSame($reponses, $reponsesRelues);
        self::assertSame('170.00', $ancienne['prixIndicatif']);
        $this->demander([$format['id'] => ['svg']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('108.25', $this->lireJson()['prixIndicatif']);
        $this->demander([$format['id'] => ['png']]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testSrv13UnChampDuneAutreFicheEstRefuseSansModificationPartielle(): void
    {
        $this->creerFiche($this->artiste, $this->ficheValide() + ['champsSupplementaires' => [
            ['categorie' => 'Autre', 'type' => 'texte'],
        ]]);
        $etranger = $this->lireJson()['champsSupplementaires'][0];
        $this->modifier(['prixBase' => '1.00', 'champsSupplementaires' => [$etranger]]);
        self::assertResponseStatusCodeSame(422);
        $this->consulterSansCompte($this->url);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('100.00', $this->lireJson()['prixBase']);
        self::assertCount(2, $this->lireJson()['champsSupplementaires']);
    }

    public function testLesDemandesRecuesGardentLesReponsesRenseigneesDeLaCommande(): void
    {
        $format = $this->format;
        $format['estObligatoire'] = true;
        $this->modifier(['champsSupplementaires' => [$format, $this->dedicace]]);
        self::assertResponseStatusCodeSame(200);
        $this->demander([$format['id'] => ['pdf', 'png'], $this->dedicace['id'] => 'Note facultative']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->lireJson()['id'];
        $this->demander([$format['id'] => ['png'], $this->dedicace['id'] => '   ']);
        self::assertResponseStatusCodeSame(201);
        $sansNote = $this->lireJson()['id'];
        $this->modifier(['champsSupplementaires' => []]);
        self::assertResponseStatusCodeSame(200);

        $this->em->clear();
        $this->navigateur->request('GET', '/api/commandes?vue=recues_en_cours', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->artiste, 'HTTP_ACCEPT' => 'application/json',
        ]);
        self::assertResponseStatusCodeSame(200);
        $commandes = array_column($this->lireJson(), null, 'id');
        self::assertSame([], $commandes[$sansNote]['reponsesFacultatives']);
        $facultatives = $commandes[$id]['reponsesFacultatives'];
        self::assertCount(1, $facultatives);
        self::assertSame('Dédicace', $facultatives[0]['question']);
        self::assertSame(['Note facultative'], $facultatives[0]['reponses']);
        $obligatoires = $commandes[$id]['reponsesObligatoires'];
        self::assertCount(1, $obligatoires);
        self::assertSame('Formats', $obligatoires[0]['question']);
        self::assertSame(['PDF', 'PNG'], $obligatoires[0]['reponses']);
    }
}
