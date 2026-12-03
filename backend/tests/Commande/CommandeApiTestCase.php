<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Tests\Prestation\PrestationApiTestCase;

abstract class CommandeApiTestCase extends PrestationApiTestCase
{
    protected function requete(string $jeton, string $methode, string $url, array $donnees = []): void
    {
        $this->navigateur->jsonRequest($methode, $url, $donnees, ['HTTP_AUTHORIZATION' => 'Bearer '.$jeton]);
    }

    protected function commander(string $client, string $artiste): int
    {
        $url = $this->creerFiche($artiste, $this->ficheValide());
        $this->requete($client, 'POST', '/api/commandes', [
            'prestationId' => (int) basename($url),
            'descriptionDemande' => 'Un portrait en couleur.',
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->lireJson()['id'];
    }

    protected function proposition(): array
    {
        return [
            'prixPropose' => '150.00',
            'messageProposition' => 'Un portrait en couleur, livré en PNG.',
            'dateLimite' => (new \DateTimeImmutable('+10 days'))->format('Y-m-d'),
        ];
    }
}
