<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testListeAfficheUniquementLesProduitsActifs(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Visible', 'priceInCents' => 14900]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Rupture', 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Caché', 'active' => false]);

        $client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Visible');
        self::assertSelectorTextContains('body', "149,00\u{00A0}€");
        self::assertSelectorTextContains('body', 'Rupture de stock');
        self::assertSelectorTextNotContains('body', 'Caché');
    }

    public function testCarteIndisponibleAfficheUneSeuleMentionDeRupture(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Épuisé', 'stock' => 0]);

        $crawler = $client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        $carte = $crawler->filter('article.carte')->first();
        self::assertSame(1, substr_count($carte->text(), 'Rupture de stock'), 'La carte ne doit contenir qu\'une occurrence.');
        self::assertCount(1, $carte->filter('.rupture'));
    }

    public function testFicheIndisponibleAfficheUneSeuleMentionDeRupture(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Épuisé', 'stock' => 0]);

        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSame(1, substr_count($crawler->filter('body')->text(), 'Rupture de stock'));
    }

    public function testDetailAffichageEtStock(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina test', 'stock' => 3]);

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ocarina test');
        self::assertSelectorTextContains('body', '3 disponibles');
    }

    public function testDetailProduitInactifRenvoie404(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['active' => false]);

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailUuidInexistantOuInvalideRenvoie404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/produit/0190a000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/produit/pas-un-uuid');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFiltreParCategorie(): void
    {
        $client = static::createClient();
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $autre = CategoryFactory::createOne(['name' => 'Autre famille']);
        ProductFactory::createOne(['name' => 'Produit ocarina', 'category' => $ocarina]);
        ProductFactory::createOne(['name' => 'Produit autre', 'category' => $autre]);

        $client->request('GET', '/catalogue/categorie/ocarina');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Produit ocarina');
        self::assertSelectorTextNotContains('body', 'Produit autre');

        $client->request('GET', '/catalogue/categorie/inconnue');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPagination(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(10, ['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/catalogue');
        self::assertResponseIsSuccessful();
        self::assertCount(9, $crawler->filter('ul.grille li'));
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $client->request('GET', '/catalogue?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('ul.grille li'));
    }

    public function testPageInvalideEstRejetee(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue?page=0');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPageGigantesqueEstRejeteeSansErreur500(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue?page=9223372036854775807');

        self::assertResponseStatusCodeSame(404);
    }
}
