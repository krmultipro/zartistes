<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve les réponses facultatives renseignées et leurs libellés à la commande.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD reponses_facultatives JSONB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande DROP COLUMN reponses_facultatives');
    }
}
