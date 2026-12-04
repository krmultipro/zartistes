<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Aligne la table utilisateur sur la structure générée par make:user.
 * Écrite à la main (et non via migrations:diff) pour conserver les données :
 * le diff automatique supprimait la colonne des mots de passe au lieu de la renommer.
 */
final class Version20261202150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Aligne utilisateur sur make:user : mdp -> password, role (texte) -> roles (JSON), index unique UNIQ_IDENTIFIER_EMAIL.';
    }

    public function up(Schema $schema): void
    {
        // Mot de passe : simple renommage, les hash existants sont conservés.
        $this->addSql('ALTER TABLE utilisateur RENAME COLUMN mdp TO password');

        // Rôle unique -> liste de rôles. ROLE_USER n'est pas stocké : getRoles() l'ajoute toujours.
        $this->addSql('ALTER TABLE utilisateur ADD roles JSON DEFAULT NULL');
        $this->addSql("UPDATE utilisateur SET roles = CASE WHEN role = 'ROLE_USER' THEN '[]'::json ELSE json_build_array(role) END");
        $this->addSql('ALTER TABLE utilisateur ALTER roles SET NOT NULL');
        $this->addSql('ALTER TABLE utilisateur DROP role');

        $this->addSql('ALTER INDEX uniq_1d1c63b3e7927c74 RENAME TO UNIQ_IDENTIFIER_EMAIL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER INDEX UNIQ_IDENTIFIER_EMAIL RENAME TO uniq_1d1c63b3e7927c74');

        // Retour à un seul rôle : on garde le premier rôle stocké, sinon ROLE_USER.
        $this->addSql("ALTER TABLE utilisateur ADD role VARCHAR(255) DEFAULT 'ROLE_USER' NOT NULL");
        $this->addSql("UPDATE utilisateur SET role = COALESCE(roles->>0, 'ROLE_USER')");
        $this->addSql('ALTER TABLE utilisateur ALTER role DROP DEFAULT');
        $this->addSql('ALTER TABLE utilisateur DROP roles');

        $this->addSql('ALTER TABLE utilisateur RENAME COLUMN password TO mdp');
    }
}
