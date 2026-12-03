<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve le prix indicatif calculé lors de la demande.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD prix_indicatif NUMERIC(16, 2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande DROP prix_indicatif');
    }
}
