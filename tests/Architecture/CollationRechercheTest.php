<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Garde-fou (ADR 0007 § 2) : la recherche s'appuie sur une collation insensible aux accents et à la casse (`_ai_ci`).
 * Un serveur configuré autrement (CI, préproduction) ferait échouer « ceramique » face à « céramique » sans erreur visible.
 */
final class CollationRechercheTest extends KernelTestCase
{
    public function testLesColonnesDeRechercheRestentInsensiblesAuxAccentsEtALaCasse(): void
    {
        self::bootKernel();
        /** @var Connection $connexion */
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');

        foreach ([['product', 'name'], ['product', 'description'], ['category', 'name']] as [$table, $colonne]) {
            $collation = $connexion->fetchOne(
                'SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $colonne],
            );

            self::assertIsString($collation, \sprintf('Colonne %s.%s introuvable.', $table, $colonne));
            self::assertMatchesRegularExpression('/_ai_ci$/', $collation, \sprintf('%s.%s doit rester insensible aux accents et à la casse (_ai_ci).', $table, $colonne));
        }
    }
}
