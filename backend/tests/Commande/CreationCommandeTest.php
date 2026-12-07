<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Commande\Entity\Commande;
use App\Tests\Prestation\PrestationApiTestCase;
use App\Transaction\Entity\Paiement;
use App\Transaction\Enum\StatutPaie;
use Symfony\Component\HttpFoundation\Response;

final class CreationCommandeTest extends PrestationApiTestCase
{
    private int $prestationId;
    private array $entetesClient;
    private string $jetonArtiste;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jetonArtiste = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $fiche['placesDisponible'] = 2;
        $this->envoyerCreation($this->jetonArtiste, $fiche);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->prestationId = $this->lireJson()['id'];
        $this->entetesClient = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->connecterCompte('ROLE_USER')];
    }

    private function envoyerDemande(string $description): void
    {
        $this->navigateur->jsonRequest('POST', '/api/commandes', [
            'prestationId' => $this->prestationId,
            'descriptionDemande' => $description,
        ], $this->entetesClient);
    }

    public function testCmd01LeClientCreeEtRelitSaDemande(): void
    {
        $description = 'Un portrait de mon chien sur fond bleu.';
        $this->envoyerDemande($description);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $creation = $this->lireJson();
        self::assertArrayHasKey('id', $creation);
        self::assertIsInt($creation['id']);
        self::assertGreaterThan(0, $creation['id']);

        $this->em->clear();
        $this->navigateur->jsonRequest('GET', '/api/commandes/'.$creation['id'], [], $this->entetesClient);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $commande = $this->lireJson();
        self::assertSame($creation['id'], $commande['id']);
        self::assertSame('DEMANDE', $commande['statut']);
        self::assertSame($description, $commande['descriptionDemande']);
        self::assertNotEmpty($commande['dateDemande']);
        $paiements = $this->em->getRepository(Paiement::class)->findBy(['commande' => $creation['id']]);
        self::assertCount(1, $paiements);
        self::assertSame(StatutPaie::EN_ATTENTE, $paiements[0]->getStatut());
    }

    public function testSrv11UneDescriptionVideEstRefuseeSansCreerDeCommande(): void
    {
        $this->envoyerDemande('');

        self::assertSame(0, $this->em->getRepository(Commande::class)->count(['prestation' => $this->prestationId]));
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertContains('descriptionDemande', array_column($this->lireJson()['violations'], 'propertyPath'));
        $this->consulterSansCompte('/api/prestations/'.$this->prestationId);
        self::assertSame(2, $this->lireJson()['placesDisponible']);
    }

    public function testChaqueDemandeReserveUnePlaceJusquaEpuisement(): void
    {
        $url = '/api/prestations/'.$this->prestationId;
        foreach ([1, 0] as $restantes) {
            $this->envoyerDemande('Un portrait au crayon.');
            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            $this->consulterSansCompte($url);
            self::assertSame($restantes, $this->lireJson()['placesDisponible']);
        }

        $this->envoyerDemande('Un portrait de plus.');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(2, $this->em->getRepository(Commande::class)->count(['prestation' => $this->prestationId]));
    }

    public function testLaCommandeEstVisibleParSonArtisteEtPriveePourLesAutres(): void
    {
        $this->envoyerDemande('Un portrait au crayon.');
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $url = '/api/commandes/'.$this->lireJson()['id'];
        $this->navigateur->jsonRequest('GET', $url, [], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->jetonArtiste]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Un portrait au crayon.', $this->lireJson()['descriptionDemande']);

        $tiers = $this->connecterCompte('ROLE_USER');
        $this->navigateur->jsonRequest('GET', $url, [], ['HTTP_AUTHORIZATION' => 'Bearer '.$tiers]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testCmd15UnArtisteNePeutPasCommanderSaProprePrestation(): void
    {
        $this->navigateur->jsonRequest('POST', '/api/commandes', [
            'prestationId' => $this->prestationId,
            'descriptionDemande' => 'Un portrait pour moi.',
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->jetonArtiste]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(0, $this->em->getRepository(Commande::class)->count(['prestation' => $this->prestationId]));
    }
}
