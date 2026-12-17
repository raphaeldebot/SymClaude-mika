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

/** Filtre par tranche de prix (euros saisis, centimes entiers côté serveur). */
final class CataloguePrixTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> */
    private function noms(Crawler $crawler): array
    {
        return $crawler->filter('ul.grille .carte-titre')->each(static fn ($n): string => trim($n->text()));
    }

    private function creerProduits(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Cerise', 'priceInCents' => 1000, 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Banane', 'priceInCents' => 2550, 'stock' => 5]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Abricot', 'priceInCents' => 9000, 'stock' => 0]);
    }

    public function testBornesIncluses(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        self::assertSame(['Cerise', 'Banane'], $this->noms($client->request('GET', '/catalogue?tri=prix-croissant&prixMin=10&prixMax=25,50')));
        self::assertSame(['Banane'], $this->noms($client->request('GET', '/catalogue?prixMin=25.50&prixMax=25.50')));
        self::assertSame(['Cerise'], $this->noms($client->request('GET', '/catalogue?prixMax=10')));
        self::assertSame(['Abricot'], $this->noms($client->request('GET', '/catalogue?prixMin=90')));
    }

    public function testCentimesExacts(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        // 25,5 = 2550 centimes ; 25,49 exclut Banane (2550) ; 25,51 l'inclut.
        self::assertSame(['Banane'], $this->noms($client->request('GET', '/catalogue?prixMin=25.5&prixMax=25.51')));
        self::assertSame([], $this->noms($client->request('GET', '/catalogue?prixMin=25.51&prixMax=89.99')));
        self::assertSame(['Cerise'], $this->noms($client->request('GET', '/catalogue?prixMax=25.49')));
    }

    public function testValeursVidesIgnorees(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        // Un formulaire GET envoie les champs vides : aucun filtre, aucune erreur.
        $crawler = $client->request('GET', '/catalogue?prixMin=&prixMax=&tri=nouveautes');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->noms($crawler));
    }

    /** @return iterable<string, array{string}> */
    public static function requetesInvalides(): iterable
    {
        yield 'texte' => ['prixMin=abc'];
        yield 'négatif' => ['prixMin=-5'];
        yield 'trois décimales' => ['prixMax=10.999'];
        yield 'notation scientifique' => ['prixMax=1e3'];
        yield 'virgule et point' => ['prixMax=1.000,50'];
        yield 'trop grand' => ['prixMax=100000.01'];
        yield 'énorme' => ['prixMax=99999999999999999999'];
        yield 'min supérieur au max' => ['prixMin=50&prixMax=20'];
        yield 'tableau' => ['prixMin[]=10'];
        yield 'injection SQL' => ['prixMax='.'1%27%20OR%20%271%27%3D%271'];
        yield 'espace interne' => ['prixMin=1%200'];
        yield 'saut de ligne final' => ['prixMin=10%0A'];
    }

    #[DataProvider('requetesInvalides')]
    public function testValeursInvalidesRenvoient404(string $requete): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $client->request('GET', '/catalogue?'.$requete);
        // « 10\n » est nettoyé par trim() : seul ce cas est accepté, tous les autres sont rejetés.
        self::assertResponseStatusCodeSame('prixMin=10%0A' === $requete ? 200 : 404);
    }

    public function testBorneHauteAcceptee(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $client->request('GET', '/catalogue?prixMax=100000');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/catalogue?prixMax=100000,00');
        self::assertResponseIsSuccessful();
    }

    public function testCombinaisonAvecTriRechercheEtStock(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $crawler = $client->request('GET', '/catalogue?q=Banane&enStock=1&prixMin=5&prixMax=30&tri=prix-decroissant');
        self::assertResponseIsSuccessful();
        self::assertSame(['Banane'], $this->noms($crawler));

        $crawler = $client->request('GET', '/catalogue?q=Banane&prixMin=26');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->noms($crawler));

        // Abricot : dans la tranche mais en rupture.
        $crawler = $client->request('GET', '/catalogue?q=Abricot&enStock=1&prixMin=80');
        self::assertSame([], $this->noms($crawler));
    }

    public function testFormulaireReaffichePrixEtEtatVide(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $crawler = $client->request('GET', '/catalogue?prixMin=50&prixMax=60');
        self::assertResponseIsSuccessful();
        self::assertSame('50', $crawler->filter('input#filtre-prix-min')->attr('value'));
        self::assertSame('60', $crawler->filter('input#filtre-prix-max')->attr('value'));
        self::assertCount(1, $crawler->filter('label[for="filtre-prix-min"]'));
        self::assertCount(1, $crawler->filter('label[for="filtre-prix-max"]'));
        self::assertSame('decimal', $crawler->filter('input#filtre-prix-min')->attr('inputmode'));
        self::assertCount(1, $crawler->filter('#filtre-prix-aide'));
        self::assertSelectorTextContains('.nb-resultats', '0 pièce');
        self::assertSelectorTextContains('.nb-resultats', 'entre 50 € et 60 €');
        self::assertSelectorTextContains('.etat-vide', 'Aucun résultat');
        self::assertCount(1, $crawler->filter('h1'));
        // Réinitialiser retire les prix.
        self::assertSame('/catalogue', $crawler->filter('.lien-reinitialisation')->attr('href'));
    }

    public function testPaginationConservePrixEtCollection(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(10, ['category' => CategoryFactory::createOne(['slug' => 'ocarina']), 'stock' => 3, 'priceInCents' => 2000]);

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?prixMin=10&prixMax=25,5');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');
        $href = (string) $crawler->filter('.pagination a[rel="next"]')->attr('href');
        self::assertStringContainsString('/catalogue/categorie/ocarina?', $href);
        self::assertStringContainsString('prixMin=10', $href);
        self::assertStringContainsString('prixMax=25,5', $href);
        self::assertStringContainsString('page=2', $href);

        $crawler = $client->request('GET', $href);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->noms($crawler));
        self::assertStringContainsString('prixMin=10', (string) $crawler->filter('.pagination a[rel="prev"]')->attr('href'));
    }

    public function testRechercheConserveLesPrix(): void
    {
        $client = static::createClient();
        $this->creerProduits();

        $crawler = $client->request('GET', '/catalogue?q=a&prixMax=30');
        self::assertSelectorTextContains('.nb-resultats', 'jusqu\'à 30 €');
        self::assertSame('a', $crawler->filter('form.filtres input[type="search"][name="q"]')->attr('value'));
        self::assertSame('30', $crawler->filter('input#filtre-prix-max')->attr('value'));
    }
}
