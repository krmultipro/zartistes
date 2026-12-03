<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203074132 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la disponibilité (facultative, 100 caractères) au profil artiste.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE profil_artiste ADD disponibilite VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE profil_artiste DROP disponibilite');
    }
}
