<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date les expirations et rattache les sessions Stripe aux paiements.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD expire_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE commande SET expire_le = date_demande + INTERVAL '7 days' WHERE statut = 'DEMANDE'
            SQL);
        // Les propositions antérieures étaient datées par leur notification au client.
        $this->addSql(<<<'SQL'
            UPDATE commande c SET expire_le = COALESCE(
                (SELECT MAX(n.date_creation) FROM notification n WHERE n.commande_id = c.id AND n.destinataire_id = c.client_id),
                CURRENT_TIMESTAMP
            ) + INTERVAL '7 days' WHERE c.statut = 'PROPOSITION'
            SQL);
        $this->addSql('ALTER TABLE paiement ADD session_checkout VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE paiement ADD numero_tentative INT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B1DC7A1E24944D26 ON paiement (session_checkout)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement DROP session_checkout, DROP numero_tentative');
        $this->addSql('ALTER TABLE commande DROP expire_le');
    }
}
