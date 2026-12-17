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
        self::assertCount(0, $crawler->filter('ul.grille-quatre'));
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

        $titres = $crawler->filter('ul.grille-quatre .carte-titre')->each(static fn ($n): string => trim($n->text()));
        self::assertSame(['Cinquieme produit', 'Quatrieme produit', 'Troisieme produit', 'Deuxieme produit'], $titres);
        self::assertCount(4, $crawler->filter('ul.grille-quatre li'));
    }

    public function testNombreDeNouveautesCoherentAvecLaGrilleDeQuatreColonnes(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(7, ['category' => CategoryFactory::createOne(), 'stock' => 5]);

        $crawler = $client->request('GET', '/');

        self::assertCount(4, $crawler->filter('ul.grille.grille-quatre > li > article.carte'), 'Quatre cartes : jamais 3 + 1 en grille de quatre colonnes.');
        $css = (string) file_get_contents(__DIR__.'/../../assets/styles/composants.css');
        self::assertMatchesRegularExpression('/min-width: 64rem\)\s*\{\s*\.grille\.grille-quatre\s*\{\s*grid-template-columns:\s*repeat\(4,/', $css);
    }

    public function testSectionsHeroCollectionsNouveautesEtArtDuSouffle(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina accueil', 'description' => 'Flûtes à poche, voix douce et ronde.']);
        $produit = ProductFactory::createOne(['category' => $categorie, 'stock' => 5]);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertCount(1, $crawler->filter('.heros .heros-visuel svg'));
        self::assertSame('Découvrir le catalogue', trim($crawler->filter('.heros-actions a.bouton:not(.bouton-secondaire)')->text()));
        self::assertSame('/catalogue', $crawler->filter('.heros-actions a.bouton:not(.bouton-secondaire)')->attr('href'));
        self::assertCount(1, $crawler->filter('.heros-actions a.bouton-secondaire[href="#collections"]'));
        self::assertSelectorTextContains('.carte-collection-description', 'voix douce et ronde');
        self::assertCount(1, $crawler->filter('section[aria-labelledby="titre-nouveautes"]'));
        self::assertCount(1, $crawler->filter('section[aria-labelledby="titre-art"] h2#titre-art'));
        self::assertSelectorTextContains('#titre-art', "L'art du souffle");
        self::assertSelectorTextContains('.art-instrument', 'ne reproduit pas le timbre acoustique réel');
        self::assertSelectorTextContains('.art-demo', 'Projet e-commerce de démonstration');
        self::assertSame('/produit/'.$produit->getId().'#instrument-titre', $crawler->filter('.art-instrument a.bouton')->attr('href'));

        // Le lien d'essai mène à une fiche active contenant l'ancre de l'instrument.
        $client->request('GET', '/produit/'.$produit->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#instrument-titre');
    }

    public function testEncartInstrumentAbsentSansProduit(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('.art-instrument'));
        self::assertSelectorTextContains('.art-demo', 'démonstration');
    }

    public function testAucunAttributStyleNiIdDupliqueSurLAccueil(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(4, ['category' => $categorie, 'stock' => 5]);

        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('[style]'));
        $ids = $crawler->filter('[id]')->each(static fn ($n): string => (string) $n->attr('id'));
        self::assertSame(array_unique($ids), $ids);
    }
}
