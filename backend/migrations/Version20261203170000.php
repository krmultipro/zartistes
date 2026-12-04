<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la date du dernier changement de mot de passe (coupe les anciennes sessions JWT).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD mot_de_passe_modifie_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP mot_de_passe_modifie_le');
    }
}
