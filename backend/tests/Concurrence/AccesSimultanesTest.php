<?php

declare(strict_types=1);

namespace App\Tests\Concurrence;

use App\Authentification\Entity\Utilisateur;
use App\Tests\ZartistApiTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accès simultanés : on rejoue pour de vrai la situation « deux requêtes au même moment ».
 *
 * Principe : une SECONDE connexion à PostgreSQL ($autreRequete) joue la requête concurrente. Elle ouvre
 * une transaction et pose un verrou (ou insère une ligne) sans valider. Pendant ce temps, on envoie la
 * requête à l'API. Pour ne pas attendre indéfiniment, l'application abandonne une attente de verrou au
 * bout de 300 ms (réglage PostgreSQL « lock_timeout », uniquement dans ce test). On vérifie ensuite que
 * l'API a bien ATTENDU (409 « en cours de modification »), puis qu'elle fonctionne une fois la
 * concurrente terminée.
 *
 * Contrairement aux autres tests, les données doivent être réellement enregistrées (COMMIT) : une autre
 * connexion ne voit pas ce qui n'est pas validé. Elles sont supprimées à la main dans tearDown().
 */
final class AccesSimultanesTest extends ZartistApiTestCase
{
    private Connection $autreRequete;

    /** @var list<string> emails des comptes à supprimer à la fin du test */
    private array $aSupprimer = [];

    protected function setUp(): void
    {
        parent::setUp();
        $connexion = $this->em->getConnection();
        $connexion->rollBack();   // on quitte la transaction de la classe parente : tout sera validé
        $connexion->executeStatement("SET lock_timeout = '300ms'");

        $this->autreRequete = DriverManager::getConnection($connexion->getParams());
    }

    protected function tearDown(): void
    {
        if ($this->autreRequete->isTransactionActive()) {
            $this->autreRequete->rollBack();
        }
        $this->autreRequete->close();

        $connexion = $this->em->getConnection();
        $connexion->executeStatement('RESET lock_timeout');
        foreach ($this->aSupprimer as $email) {
            $id = 'SELECT id FROM utilisateur WHERE email = :email';
            $connexion->executeStatement("DELETE FROM profil_artiste WHERE utilisateur_id IN ($id)", ['email' => $email]);
            $connexion->executeStatement("DELETE FROM demande_acces_artiste WHERE utilisateur_id IN ($id)", ['email' => $email]);
            $connexion->executeStatement('DELETE FROM utilisateur WHERE email = :email', ['email' => $email]);
        }

        parent::tearDown();
    }

    /** @param list<string> $roles */
    protected function creerCompte(array $roles = []): Utilisateur
    {
        $compte = parent::creerCompte($roles);
        $this->aSupprimer[] = (string) $compte->getEmail();

        return $compte;
    }

    private function demandeValide(): array
    {
        return [
            'message' => 'Illustratrice installée à Saint-Denis depuis cinq ans.',
            'portfolio' => 'https://portfolio.exemple.re/moi',
            'siret' => '73282932000074',
        ];
    }

    public function testDeuxAdministrateursNePeuventPasTraiterLaMemeDemandeEnMemeTemps(): void
    {
        $jetonClient = $this->connecter($this->creerCompte());
        $id = $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jetonClient)['id'];
        $jetonAdmin = $this->connecter($this->creerCompte(['ROLE_ADMIN']));

        // Le 1er administrateur est en train de traiter la demande : il tient un verrou sur sa ligne.
        // FOR KEY SHARE est le verrou le plus faible : il ne bloque QUE ceux qui demandent un verrou
        // FOR UPDATE. Sans le verrou de TraiterDemandeAccesProcessor, la requête passerait (SELECT puis
        // UPDATE simples) et ce test échouerait.
        $this->autreRequete->beginTransaction();
        $this->autreRequete->executeQuery('SELECT id FROM demande_acces_artiste WHERE id = ? FOR KEY SHARE', [$id]);

        // Le 2nd administrateur doit attendre : au bout de 300 ms il abandonne → 409.
        $reponse = $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'REFUSEE', 'message' => 'Portfolio insuffisant.',
        ], $jetonAdmin);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringContainsString('en cours de modification', $reponse['detail']);

        // Le 1er administrateur a terminé (verrou libéré) : la demande peut être traitée.
        $this->autreRequete->rollBack();
        $reponse = $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'REFUSEE', 'message' => 'Portfolio insuffisant.',
        ], $jetonAdmin);
        self::assertResponseIsSuccessful();
        self::assertSame('REFUSEE', $reponse['statut']);
    }

    public function testUnDoubleClicNeCreePasDeuxDemandesEnAttente(): void
    {
        $client = $this->creerCompte();
        $jeton = $this->connecter($client);

        // La 1re requête du double clic est en cours : elle tient le verrou sur la ligne de l'utilisateur.
        $this->autreRequete->beginTransaction();
        $this->autreRequete->executeQuery('SELECT id FROM utilisateur WHERE id = ? FOR KEY SHARE', [$client->getId()]);

        // La 2nde requête doit attendre la 1re (et non vérifier en même temps qu'elle).
        $reponse = $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringContainsString('en cours de modification', $reponse['detail']);

        // Une fois la 1re terminée, la demande est acceptée normalement.
        $this->autreRequete->rollBack();
        $this->requete('POST', '/api/demandes-acces', $this->demandeValide(), $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testDeuxInscriptionsSimultaneesAvecLeMemeEmailNeProvoquentPasDErreur500(): void
    {
        $email = 'course-'.bin2hex(random_bytes(4)).'@example.test';
        $this->aSupprimer[] = $email;

        // Une autre inscription avec le même email est en cours : la ligne est insérée mais pas encore
        // validée. La validation de l'API (UniqueEntity = SELECT) ne la voit donc pas encore.
        $this->autreRequete->beginTransaction();
        $this->autreRequete->executeStatement(
            "INSERT INTO utilisateur (identifiant, email, mot_de_passe, reseaux, email_est_verifie, roles) VALUES (?, ?, 'x', '[]', false, '[]')",
            ['concurrent-'.bin2hex(random_bytes(4)), $email],
        );

        $inscription = [
            'email' => $email,
            'motDePasse' => self::MOT_DE_PASSE,
            'identifiant' => 'course-'.bin2hex(random_bytes(4)),
        ];

        // La contrainte UNIQUE de la base bloque l'INSERT de l'API, qui attend de savoir si l'autre sera validée.
        // En réel, l'autre est validée (COMMIT) et la base répond « doublon » (code 23505) ; ici, l'attente
        // dépasse 300 ms (code 55P03). Dans les deux cas : réponse 409 propre, pas d'erreur 500.
        $reponse = $this->requete('POST', '/api/inscription', $inscription);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertArrayHasKey('detail', $reponse);
        self::assertStringNotContainsString('SQL', $reponse['detail']);

        // L'autre inscription est finalement annulée : l'email est libre.
        $this->autreRequete->rollBack();
        $this->requete('POST', '/api/inscription', $inscription);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }
}
