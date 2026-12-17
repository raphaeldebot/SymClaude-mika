<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Page éditoriale « Bien choisir sa flûte » : statique, accessible, liée depuis le pied de page. */
final class GuideControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerCollections(): void
    {
        ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina'])]);
        ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau'])]);
    }

    public function testLaPageRepond200AvecUnSeulTitre(): void
    {
        $client = static::createClient();
        $this->creerCollections();

        $crawler = $client->request('GET', '/guide');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('h1', 'Bien choisir sa flûte');
        self::assertSelectorTextContains('main', 'simulation');
        self::assertSelectorTextContains('title', 'Bien choisir sa flûte');
    }

    public function testLesLiensDuGuideSontValides(): void
    {
        $client = static::createClient();
        $this->creerCollections();

        $crawler = $client->request('GET', '/guide');
        $liens = $crawler->filter('main .guide a')->each(static fn ($a): string => (string) $a->attr('href'));

        self::assertSame(['/catalogue/categorie/ocarina', '/catalogue/categorie/pipeau', '/catalogue'], $liens);
        foreach ($liens as $lien) {
            $client->request('GET', $lien);
            self::assertResponseIsSuccessful($lien);
        }
    }

    public function testLeGuideSansCollectionGardeLeLienCatalogue(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/guide');

        self::assertResponseIsSuccessful();
        self::assertSame(['/catalogue'], $crawler->filter('main .guide a')->each(static fn ($a): string => (string) $a->attr('href')));
    }

    public function testLeLienDuPiedEstActifSurLaPageDuGuide(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/guide');

        $lien = $crawler->filter('footer a[href="/guide"]');
        self::assertCount(1, $lien);
        self::assertSame('page', $lien->attr('aria-current'));
        // En-tête : le lien du guide y figure (lot 4) et est le seul lien actif.
        self::assertCount(1, $crawler->filter('header a[aria-current="page"]'));
        self::assertSame('page', $crawler->filter('header a[href="/guide"]')->attr('aria-current'));

        $crawler = $client->request('GET', '/');
        self::assertSame('false', $crawler->filter('footer a[href="/guide"]')->attr('aria-current'));
        self::assertSame('false', $crawler->filter('header a[href="/guide"]')->attr('aria-current'));
    }

    public function testAucunStyleInlineEtMethodeGetSeulement(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/guide');
        self::assertCount(0, $crawler->filter('[style]'));

        $client->request('POST', '/guide');
        self::assertResponseStatusCodeSame(405);
    }
}
