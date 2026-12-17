<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\EventSubscriber\UrlCatalogueLiveSubscriber;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Pages du catalogue avec le composant Live : rendu serveur, repli sans JavaScript, URL falsifiée et synchronisation de l'URL. */
final class CatalogueLiveTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerCatalogue(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createMany(10, ['category' => $ocarina, 'stock' => 3, 'priceInCents' => 2000]);
        ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina rare', 'stock' => 0, 'priceInCents' => 9000]);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Pipeau seul', 'stock' => 1, 'priceInCents' => 1500]);
    }

    /** @return list<string> */
    private function noms(Crawler $crawler): array
    {
        return $crawler->filter('ul.grille .carte-titre')->each(static fn (Crawler $n): string => trim($n->text()));
    }

    /** @return iterable<string, array{string}> */
    public static function pagesDuCatalogue(): iterable
    {
        yield 'catalogue' => ['/catalogue'];
        yield 'Ocarina' => ['/catalogue/categorie/ocarina'];
        yield 'Pipeau' => ['/catalogue/categorie/pipeau'];
    }

    #[DataProvider('pagesDuCatalogue')]
    public function testLaPageEmbarqueLeComposantEtLeRepliSansJavaScript(string $url): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        $composant = $crawler->filter('[data-live-name-value="CatalogueProduits"]');
        self::assertCount(1, $composant);
        self::assertCount(1, $crawler->filter('#catalogue-produits'));
        // Formulaire GET classique et bouton « Appliquer » dans noscript
        $formulaire = $crawler->filter('form.filtres');
        self::assertSame('get', strtolower((string) $formulaire->attr('method')));
        self::assertStringEndsWith(strtok($url, '?'), (string) $formulaire->attr('action'));
        self::assertStringContainsString('Appliquer', $crawler->filter('form.filtres noscript')->html());
        self::assertCount(0, $crawler->filter('form.filtres > button[type="submit"]'), 'Aucun bouton « Appliquer » hors de noscript.');
        // Aucun attribut style, aucun texte « 100000 »
        self::assertSame(0, $crawler->filter('main [style]')->count());
        self::assertStringNotContainsString('100000', $crawler->filter('main')->html());
    }

    public function testGrilleEtPaginationEnLiensReels(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina');
        self::assertCount(9, $crawler->filter('ul.grille li'));
        $suivante = $crawler->filter('.pagination a[rel="next"]');
        self::assertSame('/catalogue/categorie/ocarina?page=2', $suivante->attr('href'));

        $crawler = $client->request('GET', (string) $suivante->attr('href'));
        self::assertCount(2, $crawler->filter('ul.grille li'));
        self::assertStringContainsString('Page 2 sur 2', $crawler->filter('.pagination')->text());
    }

    public function testRechargerUneUrlFiltreeRestitueLeMemeEtat(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?tri=prix-decroissant&enStock=1&prixMin=10&prixMax=50&q=rare');

        self::assertSame([], $this->noms($crawler), '« Ocarina rare » est en rupture : exclu par « en stock ».');
        self::assertCount(1, $crawler->filter('select#filtre-tri option[value="prix-decroissant"][selected]'));
        self::assertCount(1, $crawler->filter('input#filtre-stock[checked]'));
        self::assertSame('10', $crawler->filter('#filtre-prix-min')->attr('value'));
        self::assertSame('50', $crawler->filter('#filtre-prix-max')->attr('value'));
        self::assertSame('rare', $crawler->filter('#filtre-q')->attr('value'));
        self::assertCount(5, $crawler->filter('a.puce-filtre'));
        self::assertSame('/catalogue/categorie/ocarina', $crawler->filter('form.filtres a.lien-reinitialisation')->attr('href'));

        $crawler = $client->request('GET', '/catalogue/categorie/ocarina?tri=prix-decroissant&enStock=1');
        self::assertCount(9, $crawler->filter('ul.grille li'));
        self::assertSame(2, $crawler->filter('a.puce-filtre')->count());
    }

    /** @return iterable<string, array{string}> */
    public static function urlsFalsifiees(): iterable
    {
        yield 'tri inconnu' => ['/catalogue?tri=inconnu'];
        yield 'tri tableau' => ['/catalogue?tri[]=nom'];
        yield 'prix texte' => ['/catalogue?prixMin=abc'];
        yield 'prix inversés' => ['/catalogue/categorie/ocarina?prixMin=50&prixMax=20'];
        yield 'page nulle' => ['/catalogue?page=0'];
        yield 'page énorme' => ['/catalogue?page=9223372036854775807'];
        yield 'recherche trop longue' => ['/catalogue?q='.str_repeat('z', 81)];
    }

    #[DataProvider('urlsFalsifiees')]
    public function testUneUrlFalsifieeDonneToujoursUn404(string $url): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(404);
    }

    public function testLesProprietesDuComposantNePortentQueDesValeursValidees(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $crawler = $client->request('GET', '/catalogue?tri=prix-croissant&prixMin=10&enStock=1');
        $props = json_decode((string) $crawler->filter('[data-live-name-value="CatalogueProduits"]')->attr('data-live-props-value'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('prix-croissant', $props['tri']);
        self::assertSame('10', $props['prixMin']);
        self::assertSame('1', $props['enStock']);
        self::assertSame(1, $props['page']);
        self::assertNull($props['categorieSlug']);
    }

    public function testCategorieInconnueEtComportementsExistantsIntacts(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $client->request('GET', '/catalogue/categorie/inconnue');
        self::assertResponseStatusCodeSame(404);

        $crawler = $client->request('GET', '/catalogue?q=Pipeau');
        self::assertSame(['Pipeau seul'], $this->noms($crawler));
        self::assertSelectorTextContains('h1', 'Recherche dans le catalogue');
        self::assertSelectorExists('meta[name="robots"][content="noindex, follow"]');
    }

    /** Requête Live brute (comme le ferait le navigateur), avec l'URL courante dans l'en-tête X-Live-Url. */
    private function requeteLive(KernelBrowser $client, string $urlCourante, array $modifications): string
    {
        $crawler = $client->request('GET', $urlCourante);
        $props = json_decode((string) $crawler->filter('[data-live-name-value="CatalogueProduits"]')->attr('data-live-props-value'), true, flags: \JSON_THROW_ON_ERROR);

        $adresse = static::getContainer()->get(RouterInterface::class)->generate('ux_live_component', ['_live_component' => 'CatalogueProduits']);
        $client->request('POST', $adresse, ['data' => json_encode(['props' => $props, 'updated' => $modifications], \JSON_THROW_ON_ERROR)], [], ['HTTP_X_LIVE_URL' => $urlCourante]);
        self::assertResponseIsSuccessful();

        return (string) $client->getResponse()->headers->get('X-Live-Url');
    }

    public function testLUrlSynchroniseeContientLesFiltresSansValeursVides(): void
    {
        $client = static::createClient();
        $this->creerCatalogue();

        $url = $this->requeteLive($client, '/catalogue/categorie/ocarina', ['tri' => 'prix-croissant', 'enStock' => '1']);
        self::assertSame('/catalogue/categorie/ocarina?tri=prix-croissant&enStock=1', $url);

        $url = $this->requeteLive($client, '/catalogue/categorie/ocarina', ['saisiePrixMin' => '10,5']);
        self::assertSame('/catalogue/categorie/ocarina?prixMin=10%2C5', $url);

        // Saisie invalide : l'URL reste celle d'avant, sans la saisie
        $url = $this->requeteLive($client, '/catalogue/categorie/ocarina?tri=nom', ['saisiePrixMin' => 'abc']);
        self::assertSame('/catalogue/categorie/ocarina?tri=nom', $url);

        // Tri falsifié : jamais écrit dans l'URL
        $url = $this->requeteLive($client, '/catalogue', ['tri' => '<script>']);
        self::assertSame('/catalogue', $url);
    }

    /** @return iterable<string, array{string, string}> */
    public static function urlsANettoyer(): iterable
    {
        yield 'tout par défaut' => ['/catalogue?q=&tri=nouveautes&enStock=&prixMin=&prixMax=&page=1', '/catalogue'];
        yield 'filtres conservés' => ['/catalogue?q=flute&tri=nom&page=2', '/catalogue?q=flute&tri=nom&page=2'];
        yield 'autres paramètres conservés' => ['/catalogue?utm=x&page=1&q=', '/catalogue?utm=x'];
        yield 'sans paramètre' => ['/catalogue/categorie/ocarina', '/catalogue/categorie/ocarina'];
    }

    #[DataProvider('urlsANettoyer')]
    public function testNettoyageDeLUrl(string $entree, string $attendu): void
    {
        self::assertSame($attendu, UrlCatalogueLiveSubscriber::nettoyer($entree));
    }
}
