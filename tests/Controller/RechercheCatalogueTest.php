<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Recherche, nombre de résultats, réinitialisation, état vide et pagination du catalogue. */
final class RechercheCatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> */
    private function noms(Crawler $crawler): array
    {
        return $crawler->filter('ul.grille .carte-titre')->each(static fn ($n): string => trim($n->text()));
    }

    private function creerCatalogue(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        ProductFactory::createOne(['category' => $ocarina, 'description' => 'Pièce artisanale', 'name' => 'Ocarina lune', 'stock' => 10, 'priceInCents' => 4000]);
        ProductFactory::createOne(['category' => $ocarina, 'description' => 'Pièce artisanale', 'name' => 'Ocarina soleil', 'stock' => 2, 'priceInCents' => 5000]);
        ProductFactory::createOne(['category' => $ocarina, 'description' => 'Pièce artisanale', 'name' => 'Ocarina brume', 'stock' => 0, 'priceInCents' => 6000]);
        ProductFactory::createOne(['category' => $pipeau, 'description' => 'Pièce artisanale', 'name' => 'Pipeau forêt', 'stock' => 5, 'priceInCents' => 1500]);
    }

    public function testRechercheParNom(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=ocarina&tri=nom');

        self::assertResponseIsSuccessful();
        self::assertSame(['Ocarina brume', 'Ocarina lune', 'Ocarina soleil'], $this->noms($crawler));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('h1', 'Recherche dans le catalogue');
        self::assertSelectorTextNotContains('h1', 'ocarina');
        self::assertSelectorTextContains('.nb-resultats', '3 résultats pour « ocarina »');
        self::assertSelectorTextContains('title', 'Recherche : ocarina');
    }

    public function testNombreDeResultatsSingulierEtPluriel(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $client->request('GET', '/catalogue?q=forêt');
        self::assertSelectorTextContains('.nb-resultats', '1 résultat pour');
        self::assertSelectorTextNotContains('.nb-resultats', 'résultats');

        $client->request('GET', '/catalogue');
        self::assertSelectorTextContains('.nb-resultats', '4 pièces');
    }

    public function testRechercheCombineeAvecCategorieTriEtStock(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?q=ocarina&enStock=1&tri=prix-decroissant');

        self::assertSame(['Ocarina soleil', 'Ocarina lune'], $this->noms($crawler));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('h1', 'Recherche dans le catalogue');
        self::assertSelectorTextContains('.bandeau-collection', 'Ocarina');
    }

    public function testLeFormulaireDeFiltresConserveLaRecherche(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=ocarina');

        self::assertSame('ocarina', $crawler->filter('form.filtres input[type="search"][name="q"]')->attr('value'));
        self::assertSame('ocarina', $crawler->filter('header form.recherche input[name="q"]')->attr('value'));

        $crawler = $client->request('GET', '/catalogue');
        self::assertSame('', (string) $crawler->filter('form.filtres input[name="q"]')->attr('value'), 'Champ de recherche du catalogue présent mais vide.');
        self::assertCount(0, $crawler->filter('.lien-reinitialisation'), 'Pas de lien de réinitialisation sans filtre actif.');
    }

    public function testLienDeReinitialisation(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?q=lune&tri=nom');

        self::assertSame('/catalogue/categorie/ocarina', $crawler->filter('form.filtres a.lien-reinitialisation')->attr('href'));
    }

    public function testEtatSansResultat(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=introuvable');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('ul.grille'));
        self::assertSelectorTextContains('.etat-vide', 'Aucun résultat');
        self::assertSelectorTextContains('.etat-vide', 'introuvable');
        self::assertSame('/catalogue', $crawler->filter('.etat-vide a.bouton:not(.bouton-secondaire)')->attr('href'));
        self::assertSame('/catalogue', $crawler->filter('.etat-vide a.bouton-secondaire')->attr('href'));
        self::assertCount(1, $crawler->filter('h1'));
    }

    public function testLaRechercheEstEchappeeDansLaPage(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $client->request('GET', '/catalogue?q='.rawurlencode('<script>alert(1)</script>'));

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    /** @return iterable<string, array{string}> */
    public static function saisiesHostiles(): iterable
    {
        yield 'pourcentage' => ['%'];
        yield 'souligné' => ['_'];
        yield 'apostrophe' => ["'"];
        yield 'injection' => ['"; DROP TABLE product; --'];
        yield 'antislash' => ['\\'];
        yield 'octet nul' => ["a\0b"];
    }

    #[DataProvider('saisiesHostiles')]
    public function testSaisiesSpecialesSansErreur(string $saisie): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $client->request('GET', '/catalogue', ['q' => $saisie]);

        self::assertResponseIsSuccessful();
        // Le catalogue est intact : une recherche ordinaire fonctionne toujours.
        self::assertCount(4, $this->noms($client->request('GET', '/catalogue')));
    }

    public function testRechercheTropLongueEstRefusee(): void
    {
        $client = static::createClient();

        $client->request('GET', '/catalogue?q='.str_repeat('a', 200));
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/catalogue?q='.str_repeat('a', 80));
        self::assertResponseIsSuccessful();

        $client->request('GET', '/catalogue?q[]=a');
        self::assertResponseStatusCodeSame(404);
    }

    public function testRechercheVideEquivautAPasDeRecherche(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=%20%20');

        self::assertResponseIsSuccessful();
        self::assertCount(4, $this->noms($crawler));
        self::assertSelectorTextContains('h1', 'Toutes nos pièces');
    }

    public function testPaginationConserveLaRechercheEtAfficheLesNumeros(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['slug' => 'ocarina']);
        ProductFactory::createMany(25, ['category' => $categorie, 'name' => 'Ocarina de série', 'description' => 'Pièce artisanale', 'stock' => 3]);
        ProductFactory::createMany(3, ['category' => $categorie, 'name' => 'Pipeau isolé', 'description' => 'Pièce artisanale', 'stock' => 3]);

        $crawler = $client->request('GET', '/catalogue?q=ocarina&tri=nom&enStock=1&page=2');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 3');
        self::assertSelectorTextContains('.nb-resultats', '25 résultats pour « ocarina »');
        self::assertStringContainsString('2', $crawler->filter('.pagination [aria-current="page"]')->text());

        $liens = $crawler->filter('.pagination a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertNotEmpty($liens);
        foreach ($liens as $href) {
            self::assertStringContainsString('q=ocarina', $href);
            self::assertStringContainsString('tri=nom', $href);
            self::assertStringContainsString('enStock=1', $href);
        }
        self::assertSame(1, $crawler->filter('.pagination a[rel="prev"]')->count());
        self::assertSame(1, $crawler->filter('.pagination a[rel="next"]')->count());
        self::assertStringContainsString('page=3', (string) $crawler->filter('.pagination a[rel="next"]')->attr('href'));
        // Chaque numéro non courant est un lien ; la page 1 n'a pas de paramètre page.
        self::assertSame(2, $crawler->filter('.pagination-pages a')->count());
        self::assertSame(1, $crawler->filter('.pagination a[rel="prev"]')->count());
    }

    public function testPaginationElideLesPagesIntermediaires(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(90, ['category' => CategoryFactory::createOne(['slug' => 'ocarina']), 'stock' => 3]);

        $crawler = $client->request('GET', '/catalogue?page=5');

        self::assertSelectorTextContains('.pagination', 'Page 5 sur 10');
        self::assertCount(1, $crawler->filter('.pagination [aria-current="page"]'));
        self::assertGreaterThanOrEqual(1, $crawler->filter('.pagination-ellipse')->count());
        self::assertLessThan(10, $crawler->filter('.pagination-pages li')->count());
    }

    public function testDisponibiliteSurLesCartes(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?q=ocarina&tri=nom');
        $cartes = $crawler->filter('ul.grille li')->each(static fn ($li): string => preg_replace('/\s+/', ' ', trim($li->text())) ?? '');

        self::assertStringContainsString('Rupture de stock', $cartes[0]); // brume
        self::assertStringNotContainsString('En stock', $cartes[0]);
        self::assertStringContainsString('En stock', $cartes[1]); // lune (10)
        self::assertStringContainsString('Plus que 2', $cartes[2]); // soleil
        self::assertSame(1, substr_count($cartes[0], 'Rupture de stock'));
    }
}
