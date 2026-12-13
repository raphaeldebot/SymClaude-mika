<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTriFiltreTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> noms des cartes, dans l'ordre d'affichage */
    private function noms(Crawler $crawler): array
    {
        return $crawler->filter('ul.grille .carte-titre')->each(static fn ($n): string => trim($n->text()));
    }

    private function creerProduits(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Banane', 'priceInCents' => 3000, 'stock' => 5]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Abricot', 'priceInCents' => 9000, 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Cerise', 'priceInCents' => 1000, 'stock' => 2]);
    }

    public function testBarreDesCollectionsEtAriaCurrent(): void
    {
        $client = static::createClient();
        $this->creerProduits();
        CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);

        $crawler = $client->request('GET', '/catalogue');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('nav.categories[aria-label="Collections"] a[href="/catalogue/categorie/ocarina"]'));
        self::assertCount(0, $crawler->filter('nav.categories a[href="/catalogue/categorie/vide"]'));
        self::assertCount(1, $crawler->filter('nav.categories a[aria-current="page"]'));
        self::assertSelectorTextContains('nav.categories a[aria-current="page"]', 'Toutes les pièces');

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina');
        self::assertSelectorTextContains('nav.categories a[aria-current="page"]', 'Ocarina');
        self::assertSelectorTextContains('.bandeau-collection h1', 'Ocarina');
        self::assertSelectorTextContains('.bandeau-collection', '3 pièces');
        self::assertCount(1, $crawler->filter('h1'));
    }

    public function testCategorieSansProduitAffichePageVide(): void
    {
        $client = static::createClient();
        CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);

        $client->request('GET', '/catalogue/categorie/vide');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aucun produit à afficher');
    }

    public function testFormulaireDeFiltres(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $crawler = $client->request('GET', '/catalogue?tri=nom&enStock=1');
        self::assertCount(1, $crawler->filter('form.filtres[method="get"]'));
        self::assertCount(1, $crawler->filter('label[for="filtre-tri"]'));
        self::assertCount(1, $crawler->filter('select#filtre-tri option[value="nom"][selected]'));
        self::assertCount(1, $crawler->filter('input#filtre-stock[checked]'));
        self::assertCount(4, $crawler->filter('select#filtre-tri option'));
    }

    public function testTris(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        self::assertSame(['Cerise', 'Banane', 'Abricot'], $this->noms($client->request('GET', '/catalogue?tri=prix-croissant')));
        self::assertSame(['Abricot', 'Banane', 'Cerise'], $this->noms($client->request('GET', '/catalogue?tri=prix-decroissant')));
        self::assertSame(['Abricot', 'Banane', 'Cerise'], $this->noms($client->request('GET', '/catalogue?tri=nom')));
        self::assertCount(3, $this->noms($client->request('GET', '/catalogue?tri=nouveautes')));
    }

    public function testTriInconnuRenvoie404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue?tri=inconnu');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/catalogue?tri[]=nom');
        self::assertResponseStatusCodeSame(404);
    }

    public function testEnStockMasqueLesRuptures(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $noms = $this->noms($client->request('GET', '/catalogue?enStock=1&tri=nom'));
        self::assertSame(['Banane', 'Cerise'], $noms);

        $noms = $this->noms($client->request('GET', '/catalogue?enStock=0&tri=nom'));
        self::assertCount(3, $noms);
    }

    public function testEnStockInvalideNeProvoquePasDe500(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue?enStock=peut-etre');
        self::assertLessThan(500, $client->getResponse()->getStatusCode());
    }

    public function testPaginationConserveTriEtFiltre(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(10, ['category' => CategoryFactory::createOne(['slug' => 'ocarina']), 'stock' => 3]);

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?tri=prix-croissant&enStock=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');
        $href = (string) $crawler->filter('.pagination a[rel="next"]')->attr('href');
        self::assertStringContainsString('/catalogue/categorie/ocarina?', $href);
        self::assertStringContainsString('tri=prix-croissant', $href);
        self::assertStringContainsString('enStock=1', $href);
        self::assertStringContainsString('page=2', $href);

        $crawler = $client->request('GET', '/catalogue?page=2');
        self::assertStringNotContainsString('tri=', (string) $crawler->filter('.pagination a[rel="prev"]')->attr('href'));
    }

    public function testFicheProduitStructure(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina test']);

        $crawler = $client->request('GET', '/produit/'.$produit->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('nav.fil-ariane ol li'));
        self::assertCount(1, $crawler->filter('nav.fil-ariane [aria-current="page"]'));
        self::assertCount(1, $crawler->filter('h1'));
    }
}
