<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Journal d'audit tenu PAR LA BASE (traçabilité des décisions de modération).
 *
 * Un trigger écrit une ligne dans journal_audit à chaque :
 *  - création, modification ou suppression d'une sanction (mod_status) ;
 *  - changement de statut d'une demande d'accès artiste (acceptation, refus).
 * Comme c'est la base qui écrit, aucune modification n'y échappe : API, script, requête SQL directe.
 *
 * Sécurité :
 *  - l'application (rôle zartist_app) peut LIRE le journal, mais ni y écrire, ni le modifier, ni l'effacer :
 *    les droits donnés par défaut aux nouvelles tables (Version20261207090000) sont retirés ici ;
 *  - la fonction est SECURITY DEFINER : elle écrit avec les droits de son propriétaire (zartist_migrations),
 *    donc le trigger fonctionne même si l'application n'a pas le droit d'écrire dans le journal ;
 *  - session_user = rôle réellement connecté (current_user donnerait le propriétaire de la fonction).
 * RGPD : le justificatif et le SIRET ne sont jamais recopiés dans le journal (sinon leur effacement après
 * traitement ne servirait à rien). Les colonnes exclues sont passées en argument au trigger (TG_ARGV).
 *
 * La table n'a pas d'entité Doctrine : elle est exclue du schéma Doctrine (schema_filter, doctrine.yaml).
 *
 * Identifiant UUID, et non une séquence (SERIAL / IDENTITY) : après un INSERT, Doctrine lit l'id créé avec
 * lastval(), qui renvoie la DERNIÈRE séquence utilisée dans la session. Si le trigger utilisait une séquence,
 * Doctrine recevrait l'id de la ligne du journal au lieu de celui de la sanction (détecté par JournalAuditTest).
 * clock_timestamp() (heure réelle) et non now() (heure de début de la transaction) : l'ordre des lignes est conservé.
 */
final class Version20261207140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal d\'audit par trigger : sanctions et décisions sur les demandes d\'accès (sans SIRET ni justificatif).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE journal_audit (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                nom_table TEXT NOT NULL,
                operation TEXT NOT NULL,
                ligne_id INT NOT NULL,
                avant JSONB,
                apres JSONB,
                role_bdd TEXT NOT NULL,
                date_action TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
            )
            SQL);
        $this->addSql('REVOKE ALL ON journal_audit FROM zartist_app');
        $this->addSql('GRANT SELECT ON journal_audit TO zartist_app');

        $this->addSql(<<<'SQL'
            CREATE FUNCTION auditer() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                INSERT INTO journal_audit (nom_table, operation, ligne_id, avant, apres, role_bdd) VALUES (
                    TG_TABLE_NAME,
                    TG_OP,
                    CASE WHEN TG_OP = 'DELETE' THEN OLD.id ELSE NEW.id END,
                    -- Sans argument, TG_ARGV vaut NULL (pas un tableau vide) : sans COALESCE, json - NULL = NULL.
                    CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) - COALESCE(TG_ARGV, '{}') END,
                    CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) - COALESCE(TG_ARGV, '{}') END,
                    session_user
                );
                RETURN NULL;   -- trigger AFTER : la valeur renvoyée est ignorée
            END
            $$
            SQL);
        // Seul le propriétaire (et les triggers) peut appeler la fonction.
        $this->addSql('REVOKE ALL ON FUNCTION auditer() FROM PUBLIC');

        $this->addSql('CREATE TRIGGER audit_sanctions AFTER INSERT OR UPDATE OR DELETE ON mod_status FOR EACH ROW EXECUTE FUNCTION auditer()');
        $this->addSql("CREATE TRIGGER audit_decisions AFTER UPDATE OF statut ON demande_acces_artiste FOR EACH ROW EXECUTE FUNCTION auditer('justificatif', 'siret')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER audit_decisions ON demande_acces_artiste');
        $this->addSql('DROP TRIGGER audit_sanctions ON mod_status');
        $this->addSql('DROP FUNCTION auditer()');
        $this->addSql('DROP TABLE journal_audit');
    }
}
