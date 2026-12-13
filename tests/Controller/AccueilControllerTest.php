<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AccueilControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAccueilEstUnePageEtNonUneRedirection(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('h1', 'Chaque souffle raconte une histoire');
        self::assertSelectorTextContains('body', "L'art du souffle");
        self::assertSelectorTextContains('title', 'Sylphéa');
    }

    public function testGabaritCommunExposeLesElementsDeNavigation(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('a[href="#contenu"]'));
        self::assertCount(1, $crawler->filter('main#contenu'));
        self::assertCount(1, $crawler->filter('button.bouton-menu[aria-controls="navigation-principale"][aria-expanded="false"]'));
        self::assertCount(1, $crawler->filter('#navigation-principale:not([hidden])'));
        self::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]'));
        self::assertCount(2, $crawler->filter('link[rel="preload"][as="font"][crossorigin]'));
    }

    public function testUneCollectionParCategorieAyantDesProduitsActifs(): void
    {
        $client = static::createClient();
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina collection']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau collection']);
        $vide = CategoryFactory::createOne(['name' => 'Vide collection']);
        $inactive = CategoryFactory::createOne(['name' => 'Inactive collection']);
        ProductFactory::createMany(2, ['category' => $ocarina]);
        ProductFactory::createOne(['category' => $ocarina, 'active' => false]);
        ProductFactory::createOne(['category' => $pipeau]);
        ProductFactory::createOne(['category' => $inactive, 'active' => false]);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/catalogue/categorie/'.$ocarina->getSlug().'"].carte-collection-lien'));
        self::assertCount(1, $crawler->filter('a[href="/catalogue/categorie/'.$pipeau->getSlug().'"].carte-collection-lien'));
        self::assertCount(0, $crawler->filter('a[href="/catalogue/categorie/'.$vide->getSlug().'"]'));
        self::assertCount(0, $crawler->filter('a[href="/catalogue/categorie/'.$inactive->getSlug().'"]'));
        self::assertCount(2, $crawler->filter('.carte-collection'));
        self::assertSelectorTextContains('.carte-collection-lien[href$="/'.$ocarina->getSlug().'"]', '2 pièces');
        self::assertSelectorTextContains('.carte-collection-lien[href$="/'.$pipeau->getSlug().'"]', '1 pièce');
        self::assertSelectorTextNotContains('.carte-collection-lien[href$="/'.$pipeau->getSlug().'"]', '1 pièces');
    }

    public function testAccueilSansCollectionNiProduit(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#collections'));
        self::assertCount(0, $crawler->filter('ul.grille-nouveautes'));
    }

    public function testNouveautesLimiteesAQuatreDuPlusRecentAuPlusAncien(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        foreach (['Premier', 'Deuxieme', 'Troisieme', 'Quatrieme', 'Cinquieme'] as $nom) {
            ProductFactory::createOne(['category' => $categorie, 'name' => $nom.' produit']);
        }
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Inactif produit', 'active' => false]);

        $crawler = $client->request('GET', '/');

        $titres = $crawler->filter('ul.grille-nouveautes .carte-titre')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Cinquieme produit', 'Quatrieme produit', 'Troisieme produit', 'Deuxieme produit'], $titres);
        self::assertCount(4, $crawler->filter('ul.grille-nouveautes li'));
    }
}
