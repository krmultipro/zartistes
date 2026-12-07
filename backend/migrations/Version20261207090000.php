<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Autorise les écritures applicatives et réserve le journal et le schéma aux migrations.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO zartist_app');
        $this->addSql('REVOKE ALL ON TABLE public.doctrine_migration_versions FROM zartist_app');
        $this->addSql('GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO zartist_app');
        $this->addSql('ALTER DEFAULT PRIVILEGES FOR ROLE zartist_migrations IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO zartist_app');
        $this->addSql('ALTER DEFAULT PRIVILEGES FOR ROLE zartist_migrations IN SCHEMA public GRANT USAGE ON SEQUENCES TO zartist_app');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER DEFAULT PRIVILEGES FOR ROLE zartist_migrations IN SCHEMA public REVOKE USAGE ON SEQUENCES FROM zartist_app');
        $this->addSql('ALTER DEFAULT PRIVILEGES FOR ROLE zartist_migrations IN SCHEMA public REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM zartist_app');
        $this->addSql('REVOKE USAGE ON ALL SEQUENCES IN SCHEMA public FROM zartist_app');
        $this->addSql('REVOKE SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public FROM zartist_app');
    }
}
