<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Harmonisation des noms (tout en français, « nomAttribut » en PHP → « nom_attribut » en SQL).
 * RENAME COLUMN conserve les données (contrairement à DROP + ADD qu'aurait généré make:migration).
 */
final class Version20261204090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Renomme password → mot_de_passe, motif_refus → message_admin, stripe_account_id → id_compte_stripe.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur RENAME COLUMN password TO mot_de_passe');
        $this->addSql('ALTER TABLE demande_acces_artiste RENAME COLUMN motif_refus TO message_admin');
        $this->addSql('ALTER TABLE profil_artiste RENAME COLUMN stripe_account_id TO id_compte_stripe');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur RENAME COLUMN mot_de_passe TO password');
        $this->addSql('ALTER TABLE demande_acces_artiste RENAME COLUMN message_admin TO motif_refus');
        $this->addSql('ALTER TABLE profil_artiste RENAME COLUMN id_compte_stripe TO stripe_account_id');
    }
}
