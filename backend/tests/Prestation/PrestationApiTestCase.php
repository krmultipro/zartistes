<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Authentification\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

abstract class PrestationApiTestCase extends WebTestCase
{
    protected KernelBrowser $navigateur;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->navigateur = static::createClient();
        // Une seule connexion pour toutes les requêtes, y compris les GET publics.
        $this->navigateur->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
                $this->em->getConnection()->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function connecterCompte(string $role): string
    {
        $identifiant = 'recette-'.bin2hex(random_bytes(6));
        $email = $identifiant.'@example.test';
        $motDePasse = 'MotDePasseDeTest!';
        $compte = new Utilisateur(
            email: $email,
            motDePasse: password_hash($motDePasse, PASSWORD_DEFAULT),
            identifiant: $identifiant,
            roles: [$role],
            emailEstVerifie: true,
        );
        $this->em->persist($compte);
        $this->em->flush();

        $this->navigateur->jsonRequest('POST', '/api/connexion', [
            'email' => $email,
            'motDePasse' => $motDePasse,
        ]);
        self::assertResponseIsSuccessful();
        $auth = $this->lireJson();
        self::assertArrayHasKey('token', $auth);

        return $auth['token'];
    }

    protected function ficheValide(): array
    {
        return [
            'titre' => 'Portrait numérique '.bin2hex(random_bytes(6)),
            'description' => 'Portrait en couleur réalisé sur tablette.',
            'conditions' => 'Livraison au format PNG.',
            'prixBase' => '100.00',
        ];
    }

    protected function envoyerCreation(string $jeton, array $fiche): void
    {
        $this->navigateur->jsonRequest('POST', '/api/prestations', $fiche, [
            'HTTP_AUTHORIZATION' => 'Bearer '.$jeton,
        ]);
    }

    protected function creerFiche(string $jeton, array $fiche): string
    {
        $this->envoyerCreation($jeton, $fiche);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        return '/api/prestations/'.$this->lireJson()['id'];
    }

    protected function consulterSansCompte(string $url): void
    {
        // Forcer une relecture des données persistées après le POST ou le PATCH.
        $this->em->clear();
        $this->navigateur->request('GET', $url, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    protected function lireJson(): array
    {
        return json_decode($this->navigateur->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
