<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use Symfony\Component\HttpFoundation\Response;

final class ModificationPrestationTest extends PrestationApiTestCase
{
    public function testLeProprietairePeutModifierUniquementLePrix(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $url = $this->creerFiche($artiste, $fiche);

        $this->modifier($url, $artiste, ['prixBase' => '125.00']);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $publique = $this->lireJson();
        self::assertSame('125.00', $publique['prixBase']);
        self::assertSame($fiche['titre'], $publique['titre']);
        self::assertSame($fiche['description'], $publique['description']);
        self::assertSame($fiche['conditions'], $publique['conditions']);
    }

    public function testUnAutreArtisteNePeutPasModifierLePrix(): void
    {
        $proprietaire = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $url = $this->creerFiche($proprietaire, $fiche);
        $autreArtiste = $this->connecterCompte('ROLE_ARTISTE');

        $this->modifier($url, $autreArtiste, ['prixBase' => '1.00']);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($fiche['prixBase'], $this->lireJson()['prixBase']);
    }

    public function testLeProprietairePeutDepublierPuisRepublierLaMemeFiche(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $url = $this->creerFiche($artiste, $fiche);

        $this->modifier($url, $artiste, ['estActif' => false]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->modifier($url, $artiste, ['estActif' => true]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($fiche['titre'], $this->lireJson()['titre']);
    }

    private function modifier(string $url, string $jeton, array $champs): void
    {
        $this->navigateur->jsonRequest('PATCH', $url, $champs, [
            'HTTP_AUTHORIZATION' => 'Bearer '.$jeton,
            'CONTENT_TYPE' => 'application/merge-patch+json',
        ]);
    }
}
