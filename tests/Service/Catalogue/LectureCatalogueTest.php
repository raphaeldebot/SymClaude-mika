<?php

declare(strict_types=1);

namespace App\Tests\Service\Catalogue;

use App\Dto\CritereCatalogue;
use App\Enum\TriCatalogue;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\Catalogue\LectureCatalogue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class LectureCatalogueTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function lecture(): LectureCatalogue
    {
        return self::getContainer()->get(LectureCatalogue::class);
    }

    /**
     * @return list<string>
     */
    private function noms(CritereCatalogue $critere, int $parPage = 50): array
    {
        $noms = [];
        foreach ($this->lecture()->paginer($critere, $parPage)->produits as $produit) {
            $noms[] = $produit->getName();
        }

        return $noms;
    }

    public function testFiltresCombinesEtProduitsInactifsJamaisExposes(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina bleu', 'priceInCents' => 1000, 'stock' => 3]);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina rouge', 'priceInCents' => 2500, 'stock' => 0]);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina vert', 'priceInCents' => 2000, 'stock' => 2]);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina caché', 'priceInCents' => 1500, 'stock' => 9, 'active' => false]);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Pipeau simple', 'priceInCents' => 1500, 'stock' => 9]);

        $lecture = $this->lecture();
        $categorie = $ocarina;

        self::assertSame(['Ocarina bleu', 'Ocarina vert', 'Ocarina rouge'], $this->noms(new CritereCatalogue($categorie, tri: TriCatalogue::PrixCroissant)));
        self::assertSame(['Ocarina bleu', 'Ocarina vert'], $this->noms(new CritereCatalogue($categorie, tri: TriCatalogue::PrixCroissant, enStock: true)));
        self::assertSame(['Ocarina vert'], $this->noms(new CritereCatalogue($categorie, 'ocarina', TriCatalogue::Nom, true, 1500, 2000)));
        self::assertSame(['Ocarina vert', 'Ocarina rouge'], $this->noms(new CritereCatalogue($categorie, prixMinEnCentimes: 2000, tri: TriCatalogue::PrixCroissant)));
        self::assertSame(['Pipeau simple'], $this->noms(new CritereCatalogue(q: 'pipeau')));
    }

    public function testPaginationBorneeAvecFenetre(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $categorie]);

        $page = $this->lecture()->paginer(new CritereCatalogue(page: 2), 2);

        self::assertCount(2, iterator_to_array($page->produits));
        self::assertSame(3, $page->nbPages);
        self::assertSame(2, $page->pageCourante);
        self::assertSame([1, 2, 3], $page->pagesAffichees);

        self::assertSame(1, $this->lecture()->paginer(new CritereCatalogue(page: 3), 2)->produits->getIterator()->count());
    }

    public function testCatalogueVideUneSeulePage(): void
    {
        $page = $this->lecture()->paginer(new CritereCatalogue(), 9);

        self::assertSame(1, $page->nbPages);
        self::assertSame([1], $page->pagesAffichees);
    }

    public function testBornesDePrixDesProduitsActifsSeulement(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        $vide = CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);
        ProductFactory::createOne(['category' => $ocarina, 'priceInCents' => 1000]);
        ProductFactory::createOne(['category' => $ocarina, 'priceInCents' => 3000]);
        ProductFactory::createOne(['category' => $pipeau, 'priceInCents' => 600]);
        ProductFactory::createOne(['category' => $pipeau, 'priceInCents' => 99_999, 'active' => false]);
        ProductFactory::createOne(['category' => $vide, 'priceInCents' => 500, 'active' => false]);

        $lecture = $this->lecture();

        self::assertSame(['min' => 600, 'max' => 3000], $lecture->bornesPrix());
        self::assertSame(['min' => 1000, 'max' => 3000], $lecture->bornesPrix($ocarina));
        self::assertSame(['min' => 600, 'max' => 600], $lecture->bornesPrix($pipeau));
        self::assertNull($lecture->bornesPrix($vide));
    }

    public function testBornesDePrixSansProduitRenvoieNull(): void
    {
        self::assertNull($this->lecture()->bornesPrix());
    }
}
