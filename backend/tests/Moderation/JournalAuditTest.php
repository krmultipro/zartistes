<?php

declare(strict_types=1);

namespace App\Tests\Moderation;

use App\Tests\ZartistApiTestCase;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journal d'audit tenu par un trigger PostgreSQL (migration Version20261207140000).
 *
 * Vérifie que :
 *  - les décisions de modération (refus d'une demande, sanction) sont tracées par la base ;
 *  - le journal ne garde ni SIRET ni justificatif (RGPD) ;
 *  - l'application, connectée avec son rôle limité (zartist_app), ne peut ni écrire, ni modifier,
 *    ni effacer le journal : une faille dans le code PHP ne permettrait pas d'effacer les traces.
 */
final class JournalAuditTest extends ZartistApiTestCase
{
    /** Code PostgreSQL (SQLSTATE) « permission refusée ». */
    private const PERMISSION_REFUSEE = '42501';

    /** @return list<array<string, mixed>> les lignes du journal pour une ligne de la table donnée */
    private function journal(string $table, int $ligneId): array
    {
        $lignes = $this->em->getConnection()->fetchAllAssociative(
            'SELECT operation, avant, apres, role_bdd FROM journal_audit WHERE nom_table = ? AND ligne_id = ? ORDER BY date_action',
            [$table, $ligneId],
        );

        return array_map(static fn (array $ligne): array => [
            'operation' => $ligne['operation'],
            'avant' => $ligne['avant'] === null ? null : json_decode($ligne['avant'], true),
            'apres' => $ligne['apres'] === null ? null : json_decode($ligne['apres'], true),
            'role_bdd' => $ligne['role_bdd'],
        ], $lignes);
    }

    public function testLeRefusDUneDemandeEstJournaliseSansLesPiecesJustificatives(): void
    {
        $demandeur = $this->creerCompte();
        $reponse = $this->requete('POST', '/api/demandes-acces', [
            'message' => 'Illustratrice installée à Saint-Denis depuis cinq ans.',
            'portfolio' => 'https://portfolio.exemple.re/moi',
            'siret' => '73282932000074',
            'justificatif' => 'https://documents.exemple.re/domicile.pdf',
        ], $this->connecter($demandeur));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $reponse['id'];

        // Le dépôt n'est pas tracé : le trigger ne surveille que les changements de statut.
        self::assertSame([], $this->journal('demande_acces_artiste', $id));

        $this->requete('POST', "/api/demandes-acces/$id/traitement", [
            'decision' => 'REFUSEE', 'message' => 'Portfolio insuffisant.',
        ], $this->connecter($this->creerCompte(['ROLE_ADMIN'])));
        self::assertResponseIsSuccessful();

        $journal = $this->journal('demande_acces_artiste', $id);
        self::assertCount(1, $journal);
        self::assertSame('UPDATE', $journal[0]['operation']);
        self::assertSame('EN_ATTENTE', $journal[0]['avant']['statut']);
        self::assertSame('REFUSEE', $journal[0]['apres']['statut']);
        self::assertSame('Portfolio insuffisant.', $journal[0]['apres']['message_admin']);
        // Qui a agi côté base : le rôle de connexion réel (session_user), ici celui de l'application.
        self::assertSame($this->em->getConnection()->fetchOne('SELECT session_user'), $journal[0]['role_bdd']);

        // RGPD : effacés de la demande, ils ne doivent pas survivre dans le journal.
        foreach (['avant', 'apres'] as $etat) {
            self::assertArrayNotHasKey('siret', $journal[0][$etat]);
            self::assertArrayNotHasKey('justificatif', $journal[0][$etat]);
        }
    }

    public function testUneSanctionEstJournalisee(): void
    {
        $compte = $this->creerCompte();
        $this->sanctionner($compte, 'SUSPENSION', '+7 days');

        $sanctionId = (int) $this->em->getConnection()->fetchOne(
            'SELECT id FROM mod_status WHERE utilisateur_id = ?',
            [$compte->getId()],
        );
        $journal = $this->journal('mod_status', $sanctionId);

        self::assertCount(1, $journal);
        self::assertSame('INSERT', $journal[0]['operation']);
        self::assertNull($journal[0]['avant']);
        self::assertNotNull($journal[0]['apres'], 'Le contenu de la sanction doit être journalisé.');
        self::assertSame('SUSPENSION', $journal[0]['apres']['type']);
        self::assertSame($compte->getId(), $journal[0]['apres']['utilisateur_id']);
        // Le trigger ne doit pas fausser l'id que Doctrine récupère après l'INSERT (piège de lastval()).
        self::assertSame($compte->getId(), $this->em->getConnection()->fetchOne(
            'SELECT utilisateur_id FROM mod_status WHERE id = ?',
            [$journal[0]['apres']['id']],
        ));
    }

    public function testLApplicationNePeutNiEcrireNiModifierNiEffacerLeJournal(): void
    {
        $this->sanctionner($this->creerCompte(), 'AVERTISSEMENT');   // au moins une ligne dans le journal

        foreach ([
            'DELETE FROM journal_audit',
            "UPDATE journal_audit SET role_bdd = 'personne'",
            "INSERT INTO journal_audit (nom_table, operation, ligne_id, role_bdd) VALUES ('faux', 'INSERT', 1, 'faux')",
            'TRUNCATE journal_audit',
            'SELECT auditer()',
        ] as $sql) {
            $connexion = $this->em->getConnection();
            $connexion->beginTransaction();   // SAVEPOINT : l'erreur n'annule pas la transaction du test
            try {
                $connexion->executeStatement($sql);
                self::fail("La base aurait dû refuser : $sql");
            } catch (DriverException $erreur) {
                self::assertSame(self::PERMISSION_REFUSEE, $erreur->getSQLState(), $sql);
            } finally {
                $connexion->rollBack();
            }
        }
    }
}
