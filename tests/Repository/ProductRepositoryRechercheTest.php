<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Recherche libre du catalogue : LIKE avec paramètres liés, jokers neutralisés. */
final class ProductRepositoryRechercheTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return list<string> noms des produits trouvés, triés
     */
    private function chercher(?string $recherche, bool $enStock = false): array
    {
        $page = self::getContainer()->get(ProductRepository::class)->paginerActifs(new \App\Dto\CritereCatalogue(q: $recherche, tri: \App\Enum\TriCatalogue::Nom, enStock: $enStock), 50);
        $noms = [];
        foreach ($page as $produit) {
            $noms[] = $produit->getName();
        }
        sort($noms);

        return $noms;
    }

    private function creerCatalogue(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina soprano en do', 'description' => 'Céramique émaillée', 'stock' => 4]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Pipeau alto', 'description' => 'Bois de poirier, finition cire', 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Remise 50% été', 'description' => 'Série_limitée', 'stock' => 1]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina caché', 'description' => 'Inactif', 'active' => false]);
    }

    public function testRechercheDansLeNomEtLaDescriptionSansCasse(): void
    {
        $this->creerCatalogue();

        self::assertSame(['Ocarina soprano en do'], $this->chercher('OCARINA'));
        self::assertSame(['Pipeau alto'], $this->chercher('poirier'));
        self::assertSame(['Ocarina soprano en do'], $this->chercher('émaillée'));
    }

    public function testPlusieursMotsSontCombinesParEt(): void
    {
        $this->creerCatalogue();

        self::assertSame(['Ocarina soprano en do'], $this->chercher('ocarina céramique'));
        self::assertSame([], $this->chercher('ocarina poirier'));
    }

    public function testLesProduitsInactifsSontExclus(): void
    {
        $this->creerCatalogue();

        self::assertSame([], $this->chercher('caché'));
    }

    public function testCombinableAvecLeFiltreEnStock(): void
    {
        $this->creerCatalogue();

        self::assertSame(['Pipeau alto'], $this->chercher('pipeau'));
        self::assertSame([], $this->chercher('pipeau', true));
    }

    public function testRechercheVideNeFiltrePas(): void
    {
        $this->creerCatalogue();

        self::assertCount(3, $this->chercher(null));
        self::assertCount(3, $this->chercher('   '));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function saisiesSpeciales(): iterable
    {
        yield 'pourcentage littéral' => ['%', ['Remise 50% été']];
        yield 'pourcentage dans un mot' => ['50%', ['Remise 50% été']];
        yield 'souligné littéral' => ['_', ['Remise 50% été']];
        yield 'souligné dans un mot' => ['Série_limitée', ['Remise 50% été']];
        yield 'le souligné n\'est pas un joker' => ['Sér_e', []];
        yield 'point d\'exclamation (échappement)' => ['!', []];
        yield 'antislash' => ['\\', []];
        yield 'apostrophe' => ["'", []];
        yield 'injection' => ['"; DROP TABLE product; --', []];
        yield 'injection avec apostrophe' => ["' OR '1'='1", []];
    }

    /**
     * @param list<string> $attendu
     */
    #[DataProvider('saisiesSpeciales')]
    public function testLesCaracteresSpeciauxSontDesParametresLies(string $saisie, array $attendu): void
    {
        $this->creerCatalogue();

        self::assertSame($attendu, $this->chercher($saisie));
        // La table existe toujours et le catalogue est intact.
        self::assertCount(3, $this->chercher(null));
    }

    public function testRechercheTresLongueEtNombreDeMotsBornes(): void
    {
        $this->creerCatalogue();

        self::assertSame([], $this->chercher(str_repeat('a', 200)));
        self::assertSame([], $this->chercher(implode(' ', array_fill(0, 50, 'zzz'))));
    }
}
