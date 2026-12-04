<?php

declare(strict_types=1);

namespace App\Tests;

use App\Authentification\Entity\Utilisateur;
use App\Moderation\Entity\ModStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base commune des tests d'API des modules Authentification, Profil et Modération.
 *
 * Même principe que PrestationApiTestCase :
 *  - chaque test s'exécute dans une transaction annulée à la fin → la base de test reste propre ;
 *  - les clés JWT sont générées pour la suite dans tests/bootstrap.php.
 * Les comptes sont créés avec un email unique : les tests sont indépendants les uns des autres.
 */
abstract class ZartistApiTestCase extends WebTestCase
{
    protected const MOT_DE_PASSE = 'MotDePasseDeTest!';

    protected KernelBrowser $navigateur;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->navigateur = static::createClient();
        // Un seul noyau, donc une seule connexion à la base, pour toutes les requêtes du test.
        $this->navigateur->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        // Les compteurs de la limitation des connexions (login_throttling) sont stockés dans le cache :
        // on les remet à zéro pour qu'un test ne soit pas bloqué par les échecs d'un autre.
        static::getContainer()->get('cache.rate_limiter')->clear();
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

    /** @param list<string> $roles */
    protected function creerCompte(array $roles = []): Utilisateur
    {
        $identifiant = 'test-'.bin2hex(random_bytes(6));
        $compte = new Utilisateur(
            email: $identifiant.'@example.test',
            motDePasse: password_hash(self::MOT_DE_PASSE, PASSWORD_DEFAULT),
            pseudo: 'Compte de test',
            identifiant: $identifiant,
            roles: $roles,
        );
        $this->em->persist($compte);
        $this->em->flush();

        return $compte;
    }

    /** Envoie POST /api/connexion et renvoie la réponse décodée (sans vérifier le code HTTP). */
    protected function tenterConnexion(string $email, string $motDePasse): array
    {
        $this->navigateur->jsonRequest('POST', '/api/connexion', ['email' => $email, 'motDePasse' => $motDePasse]);

        return $this->lireJson();
    }

    protected function connecter(Utilisateur $compte): string
    {
        $reponse = $this->tenterConnexion((string) $compte->getEmail(), self::MOT_DE_PASSE);
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('token', $reponse);

        return $reponse['token'];
    }

    /** Requête JSON, avec le jeton si fourni. */
    protected function requete(string $methode, string $url, ?array $corps = null, ?string $jeton = null): array
    {
        $entetes = $jeton === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer '.$jeton];
        if ($corps === null) {
            $this->navigateur->request($methode, $url, server: $entetes + ['HTTP_ACCEPT' => 'application/json']);
        } else {
            $this->navigateur->jsonRequest($methode, $url, $corps, $entetes);
        }

        return $this->lireJson();
    }

    protected function lireJson(): array
    {
        $contenu = $this->navigateur->getResponse()->getContent();

        return $contenu === '' || $contenu === false ? [] : json_decode($contenu, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> les champs en erreur d'une réponse 422 */
    protected function champsEnErreur(array $reponse): array
    {
        return array_values(array_unique(array_column($reponse['violations'] ?? [], 'propertyPath')));
    }

    protected function sanctionner(Utilisateur $compte, string $type, ?string $fin = null): void
    {
        // Après une requête, Symfony réinitialise ses services : l'objet $compte n'est plus suivi par
        // Doctrine. On repart d'une référence gérée par l'EntityManager pour l'utiliser dans une relation.
        $this->em->persist(new ModStatus(
            $this->em->getReference(Utilisateur::class, $compte->getId()),
            $type,
            'Sanction de test.',
            $fin === null ? null : new DateTimeImmutable($fin),
        ));
        $this->em->flush();
    }

    /** Relit un utilisateur depuis la base (et non depuis la mémoire de Doctrine). */
    protected function relire(Utilisateur $compte): Utilisateur
    {
        $id = $compte->getId();
        $this->em->clear();

        return $this->em->find(Utilisateur::class, $id);
    }
}
