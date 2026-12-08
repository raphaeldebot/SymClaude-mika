<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CategoryRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testListerCollectionsTriParNomComptesEtImage(): void
    {
        $b = CategoryFactory::createOne(['name' => 'B collection']);
        $a = CategoryFactory::createOne(['name' => 'A collection']);
        CategoryFactory::createOne(['name' => 'C vide']);
        ProductFactory::createOne(['category' => $a, 'imageFilename' => 'ancienne.webp']);
        ProductFactory::createOne(['category' => $a, 'imageFilename' => 'recente.webp']);
        ProductFactory::createOne(['category' => $a, 'active' => false, 'imageFilename' => 'inactive.webp']);
        ProductFactory::createOne(['category' => $b, 'imageFilename' => null]);

        $collections = self::getContainer()->get(CategoryRepository::class)->listerCollections();

        self::assertCount(2, $collections);
        self::assertSame('A collection', $collections[0]->categorie->getName());
        self::assertSame(2, $collections[0]->nombreProduits);
        self::assertSame('B collection', $collections[1]->categorie->getName());
        self::assertSame(1, $collections[1]->nombreProduits);
        self::assertNull($collections[1]->image);
        self::assertContains($collections[0]->image, ['ancienne.webp', 'recente.webp']);
        self::assertNotSame('inactive.webp', $collections[0]->image);
    }

    public function testDerniersActifsLimiteOrdreEtInactifsExclus(): void
    {
        $categorie = CategoryFactory::createOne();
        foreach (['un', 'deux', 'trois'] as $nom) {
            ProductFactory::createOne(['category' => $categorie, 'name' => $nom]);
        }
        ProductFactory::createOne(['category' => $categorie, 'name' => 'inactif', 'active' => false]);

        $produits = self::getContainer()->get(ProductRepository::class)->derniersActifs(2);

        self::assertSame(['trois', 'deux'], array_map(static fn ($p): string => $p->getName(), $produits));
    }
}
