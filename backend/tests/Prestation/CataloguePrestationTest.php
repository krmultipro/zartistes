<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use Symfony\Component\HttpFoundation\Response;

final class CataloguePrestationTest extends PrestationApiTestCase
{
    public function testLeCataloguePublicAfficheLesPrestationsActivesEtLeurPrix(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $offre = $this->ficheValide();
        $this->creerFiche($artiste, $offre + ['estActif' => true]);
        $brouillon = $this->ficheValide();
        $this->creerFiche($artiste, $brouillon + ['estActif' => false]);

        $this->consulterSansCompte('/api/prestations');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $catalogue = $this->lireJson();
        self::assertSame($offre['titre'], $catalogue[0]['titre']);
        self::assertSame($offre['prixBase'], $catalogue[0]['prixBase']);
        self::assertNotContains($brouillon['titre'], array_column($catalogue, 'titre'));
    }
}
