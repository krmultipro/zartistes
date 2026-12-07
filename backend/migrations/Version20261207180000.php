<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve les questions obligatoires et les réponses lisibles au moment de la commande.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD reponses_obligatoires JSONB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande DROP COLUMN reponses_obligatoires');
    }
}
