<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Règles métier des demandes d'accès garanties PAR LA BASE, même si une requête contourne l'application
 * (script, import, autre service, bug). Jusqu'ici, seul le code PHP les vérifiait.
 *
 *  1. Index unique partiel : une seule demande EN_ATTENTE par utilisateur (CDC §4).
 *     « Partiel » = il ne porte que sur les lignes où statut = 'EN_ATTENTE' : les demandes traitées
 *     (ACCEPTEE, REFUSEE) peuvent être aussi nombreuses que l'on veut.
 *  2. CHECK sur le statut : seules les trois valeurs de l'enum StatutAcces sont acceptées.
 *  3. CHECK sur le SIRET : exactement 14 chiffres (ou vide). La clé de Luhn reste vérifiée par le DTO.
 *  4. CHECK de cohérence : une demande traitée a une date de traitement, une demande en attente n'en a pas.
 *
 * Doctrine ne gère pas les CHECK (il ne les voit pas en comparant le schéma) : ils vivent uniquement ici.
 */
final class Version20261204140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Demandes d\'accès : index unique partiel (une seule EN_ATTENTE) + CHECK statut, SIRET et date de traitement.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE UNIQUE INDEX demande_une_seule_en_attente ON demande_acces_artiste (utilisateur_id) WHERE ((statut)::text = 'EN_ATTENTE'::text)");
        $this->addSql("ALTER TABLE demande_acces_artiste ADD CONSTRAINT demande_statut_valide CHECK (statut IN ('EN_ATTENTE', 'ACCEPTEE', 'REFUSEE'))");
        $this->addSql("ALTER TABLE demande_acces_artiste ADD CONSTRAINT demande_siret_format CHECK (siret IS NULL OR siret ~ '^[0-9]{14}$')");
        $this->addSql("ALTER TABLE demande_acces_artiste ADD CONSTRAINT demande_date_traitement_coherente CHECK ((statut = 'EN_ATTENTE') = (date_traitement IS NULL))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande_acces_artiste DROP CONSTRAINT demande_date_traitement_coherente');
        $this->addSql('ALTER TABLE demande_acces_artiste DROP CONSTRAINT demande_siret_format');
        $this->addSql('ALTER TABLE demande_acces_artiste DROP CONSTRAINT demande_statut_valide');
        $this->addSql('DROP INDEX demande_une_seule_en_attente');
    }
}
