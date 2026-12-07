<?php

declare(strict_types=1);

namespace App\Tests\Moderation;

use App\Tests\ZartistApiTestCase;
use Doctrine\DBAL\Exception\DriverException;

/**
 * Intégrité assurée PAR LA BASE (compétence 7) : les règles des demandes d'accès tiennent même quand on
 * écrit directement en SQL, sans passer par l'application (script, import, bug d'un autre module).
 *
 * Chaque essai interdit est joué dans un point de sauvegarde (SAVEPOINT, créé par un beginTransaction()
 * imbriqué) : PostgreSQL l'annule seul, et le test peut continuer dans la transaction de la classe parente.
 *
 * Codes d'erreur PostgreSQL (SQLSTATE) : 23505 = doublon refusé par un index unique,
 * 23514 = contrainte CHECK non respectée.
 */
final class ContraintesBaseDemandeAccesTest extends ZartistApiTestCase
{
    private const DOUBLON = '23505';
    private const CHECK_NON_RESPECTE = '23514';

    /** Insère une demande en SQL pur. Les valeurs non précisées forment une demande en attente valide. */
    private function inserer(int $utilisateurId, array $valeurs = []): void
    {
        $ligne = $valeurs + [
            'statut' => 'EN_ATTENTE',
            'message' => 'Demande insérée directement en SQL.',
            'portfolio' => 'https://portfolio.exemple.re/sql',
            'siret' => null,
            'date_traitement' => null,
            'date_demande' => '2026-12-01 10:00:00',
            'utilisateur_id' => $utilisateurId,
        ];
        $this->em->getConnection()->insert('demande_acces_artiste', $ligne);
    }

    /** Vérifie que la base refuse l'insertion avec le code d'erreur attendu. */
    private function insertionRefusee(int $utilisateurId, array $valeurs, string $codeAttendu): void
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();   // SAVEPOINT
        try {
            $this->inserer($utilisateurId, $valeurs);
            self::fail('La base aurait dû refuser cette ligne : '.json_encode($valeurs));
        } catch (DriverException $erreur) {
            self::assertSame($codeAttendu, $erreur->getSQLState());
        } finally {
            $connexion->rollBack();       // ROLLBACK TO SAVEPOINT
        }
    }

    public function testLaBaseRefuseUneSecondeDemandeEnAttentePourLeMemeUtilisateur(): void
    {
        $id = (int) $this->creerCompte()->getId();
        $this->inserer($id);

        $this->insertionRefusee($id, [], self::DOUBLON);

        // L'index est « partiel » : les demandes déjà traitées ne comptent pas.
        $this->inserer($id, ['statut' => 'REFUSEE', 'date_traitement' => '2026-12-02 10:00:00']);
        $this->inserer($id, ['statut' => 'REFUSEE', 'date_traitement' => '2026-12-03 10:00:00']);
        // Et un autre utilisateur peut avoir sa propre demande en attente.
        $this->inserer((int) $this->creerCompte()->getId());

        $total = $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM demande_acces_artiste WHERE utilisateur_id = ?', [$id]);
        self::assertSame(3, (int) $total);
    }

    public function testLaBaseRefuseUnStatutInconnu(): void
    {
        $id = (int) $this->creerCompte()->getId();

        // Avec une date de traitement : la contrainte de cohérence statut/date est respectée, seul le CHECK
        // sur le statut peut refuser la ligne. (Sans date, la ligne était refusée par la mauvaise contrainte :
        // le test passait même sans CHECK sur le statut — détecté par la mutation M50.)
        $this->insertionRefusee($id, [
            'statut' => 'VALIDEE_PAR_MOI',
            'date_traitement' => '2026-12-02 10:00:00',
        ], self::CHECK_NON_RESPECTE);
    }

    public function testLaBaseRefuseUnSiretMalForme(): void
    {
        $id = (int) $this->creerCompte()->getId();

        $this->insertionRefusee($id, ['siret' => '7328293200007'], self::CHECK_NON_RESPECTE);    // 13 chiffres
        $this->insertionRefusee($id, ['siret' => '7328293200007A'], self::CHECK_NON_RESPECTE);   // une lettre
        $this->inserer($id, ['siret' => '73282932000074']);                                      // 14 chiffres : accepté
    }

    public function testUneDemandeTraiteeDoitAvoirUneDateDeTraitementEtUneDemandeEnAttenteAucune(): void
    {
        $id = (int) $this->creerCompte()->getId();

        $this->insertionRefusee($id, ['statut' => 'ACCEPTEE'], self::CHECK_NON_RESPECTE);
        $this->insertionRefusee($id, ['date_traitement' => '2026-12-02 10:00:00'], self::CHECK_NON_RESPECTE);
    }
}
