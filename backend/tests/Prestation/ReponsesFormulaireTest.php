<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Prestation\Entity\ChampSupplementaire;
use App\Prestation\Entity\Prestation;
use App\Prestation\Service\ValiderReponsesPrestation;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReponsesFormulaireTest extends PrestationApiTestCase
{
    public static function reponsesAuxDroits(): array
    {
        return [
            'SRV-05 - question obligatoire omise' => [true, null, false],
            'SRV-06 - un droit sélectionné' => [true, 'personnel', true],
            'SRV-07 - question facultative omise' => [false, null, true],
            'SRV-08 - deux réponses à un choix unique' => [true, ['personnel', 'commercial'], false],
        ];
    }

    #[DataProvider('reponsesAuxDroits')]
    public function testValidationDesReponses(bool $obligatoire, string|array|null $choix, bool $accepte): void
    {
        $fiche = $this->ficheValide();
        $fiche['champsSupplementaires'] = [[
            'categorie' => 'Droits',
            'type' => 'choix_unique',
            'estObligatoire' => $obligatoire,
            'options' => [
                ['code' => 'personnel', 'libelle' => 'Usage personnel'],
                ['code' => 'commercial', 'libelle' => 'Usage commercial'],
            ],
        ]];
        $this->creerFiche($this->connecterCompte('ROLE_ARTISTE'), $fiche);
        $formulaire = $this->lireJson();
        $prestation = $this->em->find(Prestation::class, $formulaire['id']);
        $idQuestion = $formulaire['champsSupplementaires'][0]['id'];
        $reponses = $choix === null ? [] : [$idQuestion => $choix];
        $validation = new ValiderReponsesPrestation($this->em->getRepository(ChampSupplementaire::class));

        if (!$accepte) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Droits');
        }
        // Une réponse acceptée passe la validation sans lever d’exception.
        $validation->valider($prestation, $reponses);
    }
}
