<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerAvecDate(string $nom, string $date, bool $actif = true): void
    {
        ProductFactory::new(['category' => CategoryFactory::findOrCreate(['name' => 'Collection tri']), 'name' => $nom, 'active' => $actif])
            ->afterInstantiate(static function (Product $produit) use ($date): void {
                $propriete = new \ReflectionProperty(Product::class, 'createdAt');
                $propriete->setValue($produit, new \DateTimeImmutable($date));
            })
            ->create();
    }

    public function testNouveautesTrieesParDateDeCreationEtNonParOrdreDInsertion(): void
    {
        // Ordre d'insertion volontairement différent de l'ordre chronologique.
        $this->creerAvecDate('Milieu', '2026-03-01 10:00:00');
        $this->creerAvecDate('Plus recent', '2026-06-01 10:00:00');
        $this->creerAvecDate('Plus ancien', '2026-01-01 10:00:00');
        $this->creerAvecDate('Inactif tres recent', '2026-12-01 10:00:00', false);

        $produits = self::getContainer()->get(ProductRepository::class)->derniersActifs(10);

        self::assertSame(
            ['Plus recent', 'Milieu', 'Plus ancien'],
            array_map(static fn (Product $p): string => $p->getName(), $produits),
            'Les nouveautés se trient par date de création décroissante, produits inactifs exclus.',
        );
    }

    public function testNouveautesLimiteAuNombreDemande(): void
    {
        foreach ([1, 2, 3, 4, 5] as $mois) {
            $this->creerAvecDate('Produit '.$mois, \sprintf('2026-%02d-01 10:00:00', $mois));
        }

        $produits = self::getContainer()->get(ProductRepository::class)->derniersActifs(4);

        self::assertSame(['Produit 5', 'Produit 4', 'Produit 3', 'Produit 2'], array_map(static fn (Product $p): string => $p->getName(), $produits));
    }
}
