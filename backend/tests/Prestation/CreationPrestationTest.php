<?php

declare(strict_types=1);

namespace App\Tests\Prestation;

use App\Authentification\Entity\Utilisateur;
use App\Prestation\Entity\Prestation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class CreationPrestationTest extends WebTestCase
{
    public function testSrv03UnClientNePeutPasCreerDePrestation(): void
    {
        $navigateur = static::createClient();
        // La connexion et le POST partagent la transaction, annulée à la fin du test.
        $navigateur->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $connexion = $em->getConnection();
        $connexion->beginTransaction();

        try {
            $identifiant = 'client1-'.bin2hex(random_bytes(6));
            $email = $identifiant.'@example.test';
            $motDePasse = 'MotDePasseDeTest!';
            $client = new Utilisateur(
                email: $email,
                password: password_hash($motDePasse, PASSWORD_DEFAULT),
                identifiant: $identifiant,
                roles: ['ROLE_USER'],
                emailEstVerifie: true,
            );
            $em->persist($client);
            $em->flush();

            $navigateur->jsonRequest('POST', '/api/connexion', [
                'email' => $email,
                'motDePasse' => $motDePasse,
            ]);
            self::assertResponseIsSuccessful();
            $auth = json_decode($navigateur->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('token', $auth);

            $titre = 'Portrait numérique '.$identifiant;
            $navigateur->jsonRequest('POST', '/api/prestations', [
                'titre' => $titre,
                'description' => 'Portrait en couleur réalisé sur tablette.',
                'conditions' => 'Livraison au format PNG.',
            ], ['HTTP_AUTHORIZATION' => 'Bearer '.$auth['token']]);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
            self::assertSame(0, $em->getRepository(Prestation::class)->count(['titre' => $titre]));
        } finally {
            $connexion->rollBack();
        }
    }
}
