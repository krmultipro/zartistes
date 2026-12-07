<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Commande\Entity\Commande;
use App\Prestation\Entity\Prestation;
use App\Profil\Entity\ProfilArtiste;
use App\Transaction\Entity\Paiement;
use PHPUnit\Framework\Attributes\DataProvider;

final class DemandeExterneTest extends CommandeApiTestCase
{
    private function preparerArtiste(bool $accepte): array
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $url = $this->creerFiche($artiste, $this->ficheValide() + ['placesDisponible' => 2]);
        $prestation = $this->em->find(Prestation::class, (int) basename($url));
        $this->em->persist(new ProfilArtiste($prestation->getArtiste(), 'Dessin', $accepte));
        $this->em->flush();

        return [$artiste, $prestation->getId()];
    }

    private function deposer(int $prestation, string $email, string $description, ?string $nom = null): void
    {
        $demande = [
            'prestationId' => $prestation, 'emailClientExterne' => $email, 'descriptionDemande' => $description,
        ];
        if ($nom !== null) {
            $demande['nomClientExterne'] = $nom;
        }
        $this->navigateur->jsonRequest('POST', '/api/commandes/externes', $demande);
    }

    public function testCmd12UnInviteTransmetSaDemandeEtSonEmailSansPaiementInterne(): void
    {
        [$artiste, $prestation] = $this->preparerArtiste(true);
        $email = 'visiteur@example.test';
        $this->deposer($prestation, $email, 'Un portrait en couleur.', ' Léa ');
        self::assertResponseStatusCodeSame(201);
        $id = $this->lireJson()['id'];
        $this->em->clear();
        $commande = $this->em->find(Commande::class, $id);
        self::assertTrue($commande->estExterne());
        self::assertNull($commande->getClient());
        self::assertSame($prestation, $commande->getPrestation()->getId());
        self::assertSame($email, $commande->getEmailClientExterne());
        self::assertSame(0, $this->em->getRepository(Paiement::class)->count(['commande' => $id]));
        $this->requete($artiste, 'GET', '/api/commandes/'.$id);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($email, $this->lireJson()['emailClientExterne']);
        self::assertSame('Léa', $this->lireJson()['nomClientExterne']);
        self::assertSame('Un portrait en couleur.', $this->lireJson()['descriptionDemande']);
    }

    public function testLeNomDuVisiteurEstFacultatif(): void
    {
        [, $prestation] = $this->preparerArtiste(true);
        $this->deposer($prestation, 'visiteur@example.test', 'Un portrait.');
        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->em->find(Commande::class, $this->lireJson()['id'])->getNomClientExterne());
    }

    public static function depotsRefuses(): array
    {
        return [
            'CMD-13 artiste refusant les demandes externes' => [false, 'visiteur@example.test', 'Un portrait.', 403, null],
            'CMD-14 email vide' => [true, '', 'Un portrait.', 422, 'emailClientExterne'],
            'CMD-18 description vide' => [true, 'visiteur@example.test', '', 422, 'descriptionDemande'],
        ];
    }

    #[DataProvider('depotsRefuses')]
    public function testLeDepotEstRefuseSansEnregistrement(bool $accepte, string $email, string $description, int $statut, ?string $champ): void
    {
        [, $prestation] = $this->preparerArtiste($accepte);
        $this->deposer($prestation, $email, $description);
        self::assertSame(0, $this->em->getRepository(Commande::class)->count(['prestation' => $prestation]));
        self::assertResponseStatusCodeSame($statut);
        if ($champ !== null) {
            self::assertContains($champ, array_column($this->lireJson()['violations'], 'propertyPath'));
        }
    }
}
