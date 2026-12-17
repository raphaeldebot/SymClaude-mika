<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Le champ de recherche prédictive est présent dans l'en-tête de toutes les pages, et le formulaire GET reste fonctionnel. */
final class RechercheEnteteGabaritTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeComposantEstDansLEnteteDesPagesPubliques(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $produit = ProductFactory::createOne(['category' => $categorie]);

        $urls = ['/', '/catalogue', '/catalogue/categorie/ocarina', '/produit/'.$produit->getId()->toRfc4122(), '/panier', '/guide', '/connexion', '/inscription'];
        foreach ($urls as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);

            $formulaire = $crawler->filter('header.entete form.recherche[role="search"]');
            self::assertCount(1, $formulaire, $url);
            self::assertSame('get', strtolower((string) $formulaire->attr('method')), $url);
            self::assertStringEndsWith('/catalogue', (string) $formulaire->attr('action'), $url);
            self::assertSame('recherche', $formulaire->attr('data-controller'), $url);

            // Un seul champ « q » et un seul composant Live dans l'en-tête (identifiants uniques)
            self::assertCount(1, $crawler->filter('#recherche-entete'), $url);
            self::assertCount(1, $formulaire->filter('input[type="search"][name="q"][role="combobox"]'), $url);
            self::assertSame('RechercheEntete', $formulaire->filter('[data-controller~="live"]')->attr('data-live-name-value'), $url);
            self::assertCount(1, $formulaire->filter('button.bouton-recherche[type="submit"]'), $url);
            self::assertCount(0, $formulaire->filter('a[role="option"]'), $url);
            self::assertCount(1, $crawler->filter('#recherche-suggestions'), $url);
        }
    }

    public function testLaPageDeRechercheConserveLaValeurSaisieSansSuggestions(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina un']);

        $crawler = $client->request('GET', '/catalogue', ['q' => 'ocarina']);

        self::assertResponseIsSuccessful();
        self::assertSame('ocarina', $crawler->filter('#recherche-entete')->attr('value'));
        self::assertCount(0, $crawler->filter('header a[role="option"]'));
    }

    public function testLeFormulaireDeRechercheSoumisEnGetMeneAuCatalogue(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina céramique']);

        $crawler = $client->request('GET', '/');
        $crawler = $client->submit($crawler->filter('header form.recherche')->form(['q' => 'ceramique']));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('q=ceramique', $client->getRequest()->getUri());
        self::assertStringContainsString('Ocarina céramique', $crawler->filter('main')->text());
    }

    public function testLeTermeDeLUrlEstEchappeDansLEntete(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/catalogue', ['q' => '"><script>alert(1)</script>']);

        self::assertCount(0, $crawler->filter('header script'));
        self::assertStringNotContainsString('<script>alert(1)</script>', (string) $client->getResponse()->getContent());
    }
}
