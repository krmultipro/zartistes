<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Notification\Entity\Notification;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

final class ExpirationCommandeTest extends CommandeApiTestCase
{
    use ClockSensitiveTrait;

    public function testLeTraitementDesEcheancesNotifieLesDeuxParticipantsUneSeuleFois(): void
    {
        $horloge = self::mockTime();
        $client = $this->connecterCompte('ROLE_USER');
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $id = $this->commander($client, $artiste);
        $avis = $this->em->getRepository(Notification::class);
        $avant = $avis->count(['commande' => $id]);
        $horloge->sleep(7 * 86400);
        $commande = (new Application(self::$kernel))->find('app:expirer-commandes');
        $tester = new CommandTester($commande);
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertSame($avant + 2, $avis->count(['commande' => $id]));
        foreach ([$client, $artiste] as $jeton) {
            $this->requete($jeton, 'GET', '/api/notifications');
            self::assertResponseStatusCodeSame(200);
            self::assertSame($id, $this->lireJson()[0]['commandeId']);
            self::assertStringContainsString('expiré', $this->lireJson()[0]['message']);
        }
    }
}
