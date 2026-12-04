<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Étape 9 : adresse de livraison copiée dans la commande (colonnes « shipping_* »). */
final class Version20261204092448 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Ajoute l'adresse de livraison (Embeddable PostalAddress) à la table customer_order.";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD shipping_recipient_name VARCHAR(200) NOT NULL, ADD shipping_line1 VARCHAR(255) NOT NULL, ADD shipping_line2 VARCHAR(255) DEFAULT NULL, ADD shipping_postal_code VARCHAR(20) NOT NULL, ADD shipping_city VARCHAR(100) NOT NULL, ADD shipping_country_code CHAR(2) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order DROP shipping_recipient_name, DROP shipping_line1, DROP shipping_line2, DROP shipping_postal_code, DROP shipping_city, DROP shipping_country_code');
    }
}
