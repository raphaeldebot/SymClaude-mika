<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Étape 10 : données de paiement sur customer_order (ADR 0004).
 */
final class Version20261207102912 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Étape 10 : référence et date de paiement de la commande (référence unique).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD payment_reference VARCHAR(100) DEFAULT NULL, ADD paid_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_order_payment_reference ON customer_order (payment_reference)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_order_payment_reference ON customer_order');
        $this->addSql('ALTER TABLE customer_order DROP payment_reference, DROP paid_at');
    }
}
