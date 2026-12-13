<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Suggestions de la fiche produit : même catégorie, actifs, hors produit courant, ordre déterministe. */
final class ProductRepositorySuggestionsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testSeulsLesProduitsActifsDeLaMemeCategorieSansLeCourantSontSuggeres(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau']);
        $courant = ProductFactory::createOne(['category' => $ocarina, 'name' => 'Courant']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Voisin A']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Voisin B']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Inactif', 'active' => false]);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Autre catégorie']);

        $noms = array_map(
            static fn ($p): string => $p->getName(),
            self::getContainer()->get(ProductRepository::class)->suggerer($courant, 4),
        );
        sort($noms);

        self::assertSame(['Voisin A', 'Voisin B'], $noms);
    }

    public function testAucuneSuggestionSiLeProduitEstSeulDansSaCategorie(): void
    {
        $seul = ProductFactory::createOne();

        self::assertSame([], self::getContainer()->get(ProductRepository::class)->suggerer($seul));
    }

    public function testLimiteEtProduitsEnStockAvantLesRuptures(): void
    {
        $categorie = CategoryFactory::createOne();
        $courant = ProductFactory::createOne(['category' => $categorie, 'name' => 'Courant']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Rupture', 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Dispo 1', 'stock' => 5]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Dispo 2', 'stock' => 5]);

        $depot = self::getContainer()->get(ProductRepository::class);
        $suggestions = $depot->suggerer($courant, 2);

        self::assertCount(2, $suggestions);
        foreach ($suggestions as $produit) {
            self::assertGreaterThan(0, $produit->getStock(), 'Les produits en stock passent avant les ruptures.');
        }
        self::assertEquals($suggestions, $depot->suggerer($courant, 2), 'Ordre déterministe.');
    }
}
