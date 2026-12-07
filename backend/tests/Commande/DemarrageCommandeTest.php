<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Authentification\Entity\Utilisateur;
use App\Commande\Entity\Commande;
use App\Commande\Enum\StatutCom;
use App\Prestation\Entity\Prestation;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DemarrageCommandeTest extends TestCase
{
    public function testCmd08UneDemandeNePeutPasDemarrerAvantPaiement(): void
    {
        $commande = new Commande(
            prestation: $this->createStub(Prestation::class),
            client: $this->createStub(Utilisateur::class),
            descriptionDemande: 'Un portrait au crayon.',
        );

        $this->expectException(DomainException::class);
        try {
            $commande->demarrer();
        } finally {
            self::assertSame(StatutCom::DEMANDE, $commande->getStatut());
        }
    }
}
