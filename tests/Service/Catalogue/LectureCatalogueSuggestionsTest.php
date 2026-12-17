<?php

declare(strict_types=1);

namespace App\Tests\Service\Catalogue;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\Catalogue\LectureCatalogue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Suggestions de la recherche de l'en-tête via le service de lecture unique. */
final class LectureCatalogueSuggestionsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function lecture(): LectureCatalogue
    {
        return self::getContainer()->get(LectureCatalogue::class);
    }

    public function testMoinsDeDeuxCaracteresRienNEstCherche(): void
    {
        CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);

        self::assertTrue($this->lecture()->suggestions('o')->estVide());
        self::assertTrue($this->lecture()->suggestions('   ')->estVide());
        self::assertSame('', LectureCatalogue::normaliserSaisie(' o '));
        self::assertSame('oc', LectureCatalogue::normaliserSaisie('  oc '));
    }

    public function testProduitsEtCollectionsBornes(): void
    {
        foreach (range(1, 4) as $i) {
            $categorie = CategoryFactory::createOne(['name' => \sprintf('Flûte %d', $i), 'slug' => \sprintf('flute-%d', $i)]);
            foreach (range(1, 3) as $j) {
                ProductFactory::createOne(['category' => $categorie, 'name' => \sprintf('Flûte %d-%d', $i, $j)]);
            }
        }

        $suggestions = $this->lecture()->suggestions('flute');

        self::assertCount(LectureCatalogue::SUGGESTIONS_PRODUITS_MAX, $suggestions->produits);
        self::assertCount(LectureCatalogue::SUGGESTIONS_COLLECTIONS_MAX, $suggestions->collections);
        self::assertSame(9, $suggestions->nombre());
    }

    public function testSaisieTropLongueTronquee(): void
    {
        self::assertSame(80, mb_strlen(LectureCatalogue::normaliserSaisie(str_repeat('é', 300))));
    }
}
