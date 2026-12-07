<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve le nom facultatif du visiteur pour les demandes externes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD nom_client_externe VARCHAR(180) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande DROP COLUMN nom_client_externe');
    }
}
