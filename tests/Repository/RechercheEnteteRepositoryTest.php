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

/** Suggestions de la recherche de l'en-tête : bornes, accents, casse, produits inactifs, jokers. */
final class RechercheEnteteRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function produits(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    private function categories(): CategoryRepository
    {
        return self::getContainer()->get(CategoryRepository::class);
    }

    /**
     * @param list<\App\Entity\Product> $produits
     *
     * @return list<string>
     */
    private static function noms(array $produits): array
    {
        return array_map(static fn ($p): string => $p->getName(), $produits);
    }

    public function testAccentsEtCasseIgnores(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina en céramique']);

        self::assertSame(['Ocarina en céramique'], self::noms($this->produits()->suggererParNom('ceramique', 6)));
        self::assertSame(['Ocarina en céramique'], self::noms($this->produits()->suggererParNom('CÉRAMIQUE', 6)));
        self::assertSame(['Ocarina en céramique'], self::noms($this->produits()->suggererParNom('cÉrAmIqUe', 6)));
    }

    public function testBorneAuLimiteEtPrefixesEnPremier(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        foreach (range(1, 8) as $i) {
            ProductFactory::createOne(['category' => $categorie, 'name' => \sprintf('Zéphyr oc %d', $i)]);
        }
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina début']);

        $noms = self::noms($this->produits()->suggererParNom('oc', 6));

        self::assertCount(6, $noms);
        self::assertSame('Ocarina début', $noms[0], 'Le nom qui commence par la saisie passe avant les autres.');
    }

    public function testProduitsInactifsJamaisRenvoyes(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina caché', 'active' => false]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina visible']);

        self::assertSame(['Ocarina visible'], self::noms($this->produits()->suggererParNom('ocarina', 6)));
    }

    public function testRechercheAussiParNomDeCategorieEtEtEntreLesMots(): void
    {
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Flûte douce']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Flûte ronde']);

        self::assertSame(['Flûte douce'], self::noms($this->produits()->suggererParNom('pipeau', 6)));
        self::assertSame(['Flûte ronde'], self::noms($this->produits()->suggererParNom('flute ocarina', 6)));
        self::assertSame([], $this->produits()->suggererParNom('flute inconnu', 6));
    }

    public function testJokersEtCaractereDEchappementNeutralises(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina simple']);

        self::assertSame([], $this->produits()->suggererParNom('%', 6));
        self::assertSame([], $this->produits()->suggererParNom('_', 6));
        self::assertSame([], $this->produits()->suggererParNom('!', 6));
        self::assertSame([], $this->produits()->suggererParNom('o_arina', 6));
        self::assertSame([], $this->produits()->suggererParNom('o%a', 6));
        self::assertSame([], $this->produits()->suggererParNom('   ', 6));

        // Le caractère littéral est bien cherché, sans jouer le rôle de joker.
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Remise 50% flûte']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Remise 500 flûte']);
        self::assertSame(['Remise 50% flûte'], self::noms($this->produits()->suggererParNom('50%', 6)));
        self::assertSame([], $this->produits()->suggererParNom('5%0', 6));
    }

    public function testCollectionsActivesSeulementBornees(): void
    {
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        CategoryFactory::createOne(['name' => 'Pipeau vide', 'slug' => 'pipeau-vide']);
        $inactive = CategoryFactory::createOne(['name' => 'Pipeau caché', 'slug' => 'pipeau-cache']);
        ProductFactory::createOne(['category' => $pipeau]);
        ProductFactory::createOne(['category' => $inactive, 'active' => false]);

        $noms = static fn (string $q): array => array_map(
            static fn ($c): string => $c->getName(),
            self::getContainer()->get(CategoryRepository::class)->rechercherCollections($q, 3),
        );

        // Seule la collection ayant un produit actif est proposée (accents et casse ignorés).
        self::assertSame(['Pipeau'], $noms('PIPÉ'));
        self::assertSame([], $noms('zzz'));
    }

    public function testCollectionsLimiteEtJokers(): void
    {
        foreach (range(1, 5) as $i) {
            $c = CategoryFactory::createOne(['name' => \sprintf('Famille %d', $i), 'slug' => \sprintf('famille-%d', $i)]);
            ProductFactory::createOne(['category' => $c]);
        }

        self::assertCount(3, $this->categories()->rechercherCollections('famille', 3));
        self::assertSame([], $this->categories()->rechercherCollections('%', 3));
        self::assertSame([], $this->categories()->rechercherCollections('', 3));
    }
}
