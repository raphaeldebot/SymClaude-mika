<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Exception\StockInsuffisantException;
use App\Factory\ProductFactory;
use App\Service\Admin\StockService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StockServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): StockService
    {
        return static::getContainer()->get(StockService::class);
    }

    private function stockEnBase(\App\Entity\Product $produit): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    public function testAjoutDeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);

        $nouveau = $this->service()->ajuster($produit, 5, 'Réassort');

        self::assertSame(10, $nouveau, 'Le nouveau stock renvoyé doit être 10.');
        self::assertSame(10, $this->stockEnBase($produit));
    }

    public function testRetraitDeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);

        $nouveau = $this->service()->ajuster($produit, -3);

        self::assertSame(2, $nouveau);
        self::assertSame(2, $this->stockEnBase($produit));
    }

    public function testRetraitDuStockExactEstPossible(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);

        self::assertSame(0, $this->service()->ajuster($produit, -3));
    }

    public function testRetraitExcessifLeveUneExceptionEtLaisseLeStockInchange(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        try {
            $this->service()->ajuster($produit, -3);
            self::fail('Une StockInsuffisantException était attendue.');
        } catch (StockInsuffisantException) {
            self::assertSame(2, $this->stockEnBase($produit), 'Le stock ne doit pas changer.');
        }
    }

    public function testDeltaNulRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->ajuster($produit, 0);
    }

    public function testAjustementCommutatifAvecUneVenteConcurrente(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        // Vente concurrente en DBAL, entre la lecture de l'entité et l'ajustement.
        static::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET stock = stock - 4 WHERE id = ?', [$produit->getId()->toBinary()]);

        self::assertSame(8, $this->service()->ajuster($produit, 2), 'L\'ajustement relatif doit s\'appliquer au stock réel (6 + 2).');
    }
}
