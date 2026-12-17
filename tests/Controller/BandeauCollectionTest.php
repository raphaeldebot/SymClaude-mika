<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Bandeaux du catalogue, des collections et de la recherche (lot 6 du plan de refonte UX). */
final class BandeauCollectionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerCatalogue(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina', 'description' => 'Flûte globulaire en céramique.']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau', 'description' => null]);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina un', 'imageFilename' => 'aaaaaaaaaaaa.webp']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina deux', 'imageFilename' => 'bbbbbbbbbbbb.webp']);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina inactif', 'active' => false, 'imageFilename' => 'cccccccccccc.webp']);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Pipeau seul', 'description' => 'Flûte à bec.', 'imageFilename' => null]);
    }

    public function testBandeauDeCollection(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('.bandeau-collection h1', 'Ocarina');
        self::assertSelectorTextContains('.bandeau-collection .bandeau-description', 'Flûte globulaire en céramique.');
        self::assertSelectorTextContains('.bandeau-collection .bandeau-compteur', '2 pièces dans cette collection');
        self::assertSelectorTextContains('title', 'Ocarina');

        $fil = $crawler->filter('.bandeau-collection nav.fil-ariane');
        self::assertSame('Fil d\'Ariane', $fil->attr('aria-label'));
        self::assertSame(['Accueil', 'Catalogue', 'Ocarina'], $fil->filter('li')->each(static fn ($li): string => trim($li->text())));
        self::assertSame('/', $fil->filter('li a')->eq(0)->attr('href'));
        self::assertSame('/catalogue', $fil->filter('li a')->eq(1)->attr('href'));
        self::assertCount(2, $fil->filter('a'), 'La page courante n\'est pas un lien.');
        self::assertSame('Ocarina', trim($fil->filter('[aria-current="page"]')->text()));
        // Mosaïque : seulement les images des produits actifs de la collection, décoratives.
        self::assertCount(2, $crawler->filter('.bandeau-mosaique img'));
        self::assertSame(['', ''], $crawler->filter('.bandeau-mosaique img')->each(static fn ($i): string => (string) $i->attr('alt')));
        self::assertSame('true', $crawler->filter('.bandeau-visuel')->attr('aria-hidden'));
    }

    public function testBandeauDuCatalogue(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue');

        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('.bandeau-collection h1', 'Toutes nos pièces');
        self::assertSelectorTextContains('.bandeau-compteur', '3 pièces réparties en 2 collections');
        $fil = $crawler->filter('.bandeau-collection nav.fil-ariane');
        self::assertSame(['Accueil', 'Catalogue'], $fil->filter('li')->each(static fn ($li): string => trim($li->text())));
        self::assertSame('Catalogue', trim($fil->filter('[aria-current="page"]')->text()));
        self::assertCount(1, $fil->filter('a'));
        // Une image par collection qui en a une (la collection sans image n'en fournit pas).
        self::assertCount(1, $crawler->filter('.bandeau-mosaique img'));
    }

    public function testCollectionSansImageAfficheLOrnementSeul(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/pipeau');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.bandeau-mosaique'));
        self::assertCount(1, $crawler->filter('.bandeau-visuel .ornement-instruments'));
        self::assertCount(0, $crawler->filter('.bandeau-description'), 'Sans description en base, aucun paragraphe vide.');
        self::assertSelectorTextContains('.bandeau-compteur', '1 pièce dans cette collection');
    }

    public function testRechercheTitreClairSansRepetitionAvecLeCompteur(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=ocarina');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame('Recherche dans le catalogue', trim($crawler->filter('h1')->text()));
        self::assertSelectorTextContains('title', 'Recherche : ocarina');
        self::assertCount(0, $crawler->filter('.bandeau-compteur'), 'Le seul compteur de la page de recherche est celui du composant.');
        self::assertCount(0, $crawler->filter('.bandeau-visuel'));
        self::assertSelectorTextContains('.nb-resultats', '2 résultats pour « ocarina »');
        self::assertSame(['Accueil', 'Catalogue', 'Recherche'], $crawler->filter('.fil-ariane li')->each(static fn ($li): string => trim($li->text())));
        self::assertSame('Recherche', trim($crawler->filter('.fil-ariane [aria-current="page"]')->text()));
    }

    public function testRechercheDansUneCollectionGardeUnFilCoherent(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?q=un');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame(['Accueil', 'Catalogue', 'Ocarina', 'Recherche'], $crawler->filter('.fil-ariane li')->each(static fn ($li): string => trim($li->text())));
        self::assertSelectorTextContains('title', 'Recherche : un dans Ocarina');
    }

    public function testAucunAttributStyleDansLesBandeaux(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        foreach (['/catalogue', '/catalogue/categorie/ocarina', '/catalogue/categorie/pipeau', '/catalogue?q=ocarina'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertCount(0, $crawler->filter('.bandeau-collection [style]'), $url);
        }
    }
}
