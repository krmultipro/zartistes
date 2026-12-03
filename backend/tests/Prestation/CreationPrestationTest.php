<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Prestation\Entity\Prestation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

final class CreationPrestationTest extends PrestationApiTestCase
{
    public function testSrv01Et04UnVisiteurRetrouveLaPrestationEtSonFormulaire(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $droits = [
            ['Usage personnel', 'personnel', '0.00', true],
            ['Impression', 'impression', '20.00', false],
            ['Diffusion commerciale', 'commercial', '50.00', false],
        ];
        foreach ($droits as [$libelle, $code, $supplement, $obligatoire]) {
            $fiche['champsSupplementaires'][] = [
                'categorie' => 'Droits',
                'description' => $libelle,
                'type' => 'choix_multiple',
                'estObligatoire' => $obligatoire,
                'options' => [['code' => $code, 'libelle' => $libelle]],
                'prixSupplementaire' => $supplement,
            ];
        }

        $url = $this->creerFiche($artiste, $fiche);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $publique = $this->lireJson();
        foreach (['titre', 'description', 'conditions', 'prixBase'] as $propriete) {
            self::assertSame($fiche[$propriete], $publique[$propriete]);
        }
        self::assertCount(3, $publique['champsSupplementaires']);
        $champs = array_column($publique['champsSupplementaires'], null, 'description');
        foreach ($droits as [$libelle, $code, $supplement, $obligatoire]) {
            self::assertArrayHasKey($libelle, $champs);
            $champ = $champs[$libelle];
            self::assertSame('Droits', $champ['categorie']);
            self::assertSame('choix_multiple', $champ['type']);
            self::assertSame($obligatoire, $champ['estObligatoire']);
            self::assertSame($supplement, $champ['prixSupplementaire']);
            self::assertCount(1, $champ['options']);
            self::assertSame($code, $champ['options'][0]['code']);
            self::assertSame($libelle, $champ['options'][0]['libelle']);
        }
    }

    public static function champsRequis(): array
    {
        return [
            'description absente' => ['description'],
            'conditions absentes' => ['conditions'],
        ];
    }

    #[DataProvider('champsRequis')]
    public function testSrv02UneFicheActiveIncompleteEstRefusee(string $champ): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $fiche = $this->ficheValide();
        $fiche['estActif'] = true;
        unset($fiche[$champ]);

        $this->envoyerCreation($artiste, $fiche);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertContains($champ, array_column($this->lireJson()['violations'], 'propertyPath'));
        self::assertSame(0, $this->em->getRepository(Prestation::class)->count(['titre' => $fiche['titre']]));
    }

    public function testSrv03UnClientNePeutPasCreerDePrestation(): void
    {
        $client = $this->connecterCompte('ROLE_USER');
        $fiche = $this->ficheValide();
        $this->envoyerCreation($client, $fiche);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->em->getRepository(Prestation::class)->count(['titre' => $fiche['titre']]));
    }
}
