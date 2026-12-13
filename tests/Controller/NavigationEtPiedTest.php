<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** En-tête (navigation, recherche, compte, panier) et pied de page : liens selon l'état de connexion, états actifs. */
final class NavigationEtPiedTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerCollections(): void
    {
        ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina'])]);
        ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau'])]);
        // Catégorie sans produit actif : absente des collections.
        CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);
    }

    public function testEnTeteAnonyme(): void
    {
        $client = static::createClient();
        $this->creerCollections();

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $entete = $crawler->filter('header.entete');
        self::assertCount(1, $entete->filter('a.marque[href="/"]'));
        self::assertSame(['Accueil', 'Catalogue', 'Ocarina', 'Pipeau'], $entete->filter('nav[aria-label="Navigation principale"] a')->each(static fn ($a): string => trim($a->text())));
        self::assertCount(1, $entete->filter('nav a[href="/catalogue/categorie/ocarina"]'));
        self::assertCount(0, $entete->filter('a[href="/catalogue/categorie/vide"]'));
        self::assertSame(['Se connecter', 'Créer un compte'], $entete->filter('nav[aria-label="Compte"] a')->each(static fn ($a): string => trim($a->text())));
        self::assertCount(0, $entete->filter('form.form-deconnexion'));
        self::assertCount(0, $entete->filter('a[href="/admin"]'));
        self::assertCount(0, $entete->filter('a[href="/compte"]'));
        // Icônes SVG décoratives, compteur Live et bouton son conservés.
        self::assertGreaterThanOrEqual(3, $entete->filter('svg.icone-nav[aria-hidden="true"]')->count());
        self::assertCount(1, $entete->filter('.compteur-panier a[href="/panier"]'));
        self::assertCount(1, $entete->filter('button.bouton-son'));
    }

    public function testRechercheDeLEnTeteFonctionneSansJavaScript(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        $formulaire = $crawler->filter('header form.recherche');
        self::assertCount(1, $formulaire);
        self::assertSame('get', strtolower((string) $formulaire->attr('method')));
        self::assertSame('/catalogue', $formulaire->attr('action'));
        self::assertSame('search', $formulaire->filter('input[name="q"]')->attr('type'));
        self::assertSame('80', $formulaire->filter('input[name="q"]')->attr('maxlength'));
        // Étiquette accessible reliée au champ.
        $id = (string) $formulaire->filter('input[name="q"]')->attr('id');
        self::assertCount(1, $formulaire->filter('label[for="'.$id.'"]'));
        self::assertCount(1, $formulaire->filter('button[type="submit"]'));
    }

    public function testEnTeteConnecte(): void
    {
        $client = static::createClient();
        $this->creerCollections();
        $client->loginUser(UserFactory::createOne(['firstName' => 'Ada <b>']));

        $crawler = $client->request('GET', '/catalogue');

        $compte = $crawler->filter('header nav[aria-label="Compte"]');
        self::assertSame('Bonjour, Ada <b>', trim($compte->filter('.salutation')->text()));
        self::assertStringNotContainsString('<b>', (string) $client->getResponse()->getContent());
        self::assertSame(['Mon compte', 'Mes commandes'], $compte->filter('a')->each(static fn ($a): string => trim($a->text())));
        self::assertCount(0, $compte->filter('a[href="/admin"]'));
        self::assertCount(0, $compte->filter('a[href="/connexion"]'));
    }

    public function testDeconnexionEnPostAvecJeton(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/catalogue');

        $formulaire = $crawler->filter('header form.form-deconnexion');
        self::assertCount(1, $formulaire);
        self::assertSame('post', strtolower((string) $formulaire->attr('method')));
        self::assertSame('/deconnexion', $formulaire->attr('action'));
        self::assertNotSame('', (string) $formulaire->filter('input[name="_csrf_token"]')->attr('value'));
        self::assertCount(1, $formulaire->filter('button[type="submit"]'));
        // Aucun lien GET de déconnexion.
        self::assertCount(0, $crawler->filter('a[href="/deconnexion"]'));
    }

    public function testLeLienAdministrationEstReserveAuxAdministrateurs(): void
    {
        $client = static::createClient();

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/');
        self::assertSelectorNotExists('header a[href="/admin"]');

        $client->loginUser(UserFactory::new()->admin()->create());
        $crawler = $client->request('GET', '/');
        self::assertCount(1, $crawler->filter('header a[href="/admin"]'));
        self::assertSelectorTextContains('header a[href="/admin"]', 'Administration');
        self::assertCount(1, $crawler->filter('header a[href="/compte/commandes"]'));
    }

    /** @return iterable<string, array{string, string, bool}> URL, texte du lien actif, connecté */
    public static function pagesActives(): iterable
    {
        yield 'accueil' => ['/', 'Accueil', false];
        yield 'catalogue' => ['/catalogue', 'Catalogue', false];
        yield 'collection' => ['/catalogue/categorie/ocarina', 'Ocarina', false];
        yield 'connexion' => ['/connexion', 'Se connecter', false];
        yield 'inscription' => ['/inscription', 'Créer un compte', false];
        yield 'panier' => ['/panier', 'Panier', false];
        yield 'compte' => ['/compte', 'Mon compte', true];
        yield 'commandes' => ['/compte/commandes', 'Mes commandes', true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pagesActives')]
    public function testUnSeulLienActifDansLEnTete(string $url, string $texte, bool $connecte): void
    {
        $client = static::createClient();
        $this->creerCollections();
        if ($connecte) {
            $client->loginUser(UserFactory::createOne());
        }

        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $actifs = $crawler->filter('header a[aria-current="page"]');
        self::assertCount(1, $actifs, 'Un seul lien actif dans l\'en-tête.');
        self::assertStringContainsString($texte, $actifs->text());
        // Les autres liens portent explicitement aria-current="false" (même écriture partout).
        self::assertGreaterThan(0, $crawler->filter('header nav a[aria-current="false"]')->count());
    }

    public function testLaFicheProduitActiveLeCatalogue(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();

        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        self::assertCount(1, $crawler->filter('header a[aria-current="page"]'));
        self::assertSelectorTextContains('header a[aria-current="page"]', 'Catalogue');
    }

    public function testLeLienDuPanierResteActifApresUnRafraichissementLive(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/panier');

        // Le compteur Live mémorise son état actif (LiveProp) : le rafraîchissement n'a pas la route de la page.
        self::assertStringContainsString('"actif":true', html_entity_decode((string) $crawler->filter('.compteur-panier')->attr('data-live-props-value')));
    }

    public function testPiedDePageAnonyme(): void
    {
        $client = static::createClient();
        $this->creerCollections();

        $crawler = $client->request('GET', '/');

        $pied = $crawler->filter('footer.pied');
        self::assertCount(1, $pied);
        self::assertSelectorTextContains('footer .pied-nom', 'Sylphéa');
        self::assertSelectorTextContains('footer .pied-signature', "L'art du souffle");
        self::assertCount(1, $pied->filter('svg.marque-logo'));
        self::assertSelectorTextContains('footer .pied-mention', 'boutique de démonstration');
        self::assertSelectorTextContains('footer .pied-mention', 'aucune vente réelle');

        $hrefs = $pied->filter('nav a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertSame(['/', '/catalogue', '/catalogue/categorie/ocarina', '/catalogue/categorie/pipeau', '/guide', '/panier', '/connexion', '/inscription'], $hrefs);
        self::assertCount(2, $pied->filter('nav'));
    }

    public function testPiedDePageConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/');

        $hrefs = $crawler->filter('footer nav a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertContains('/compte', $hrefs);
        self::assertContains('/compte/commandes', $hrefs);
        self::assertNotContains('/connexion', $hrefs);
        self::assertNotContains('/inscription', $hrefs);
    }

    public function testTousLesLiensDuPiedExistent(): void
    {
        $client = static::createClient();
        $this->creerCollections();
        $liens = $client->request('GET', '/')->filter('footer nav a')->each(static fn ($a): string => (string) $a->attr('href'));

        foreach ($liens as $lien) {
            $client->request('GET', $lien);
            self::assertLessThan(400, $client->getResponse()->getStatusCode(), $lien);
        }
    }

    public function testMenuMobileAccessibleEtUtilisableSansJs(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        // Le bouton commande le panneau ; le panneau est rendu déplié (pas d'attribut hidden) : sans JS tout reste accessible.
        self::assertCount(1, $crawler->filter('header [data-controller="menu"], header[data-controller="menu"]'));
        self::assertCount(1, $crawler->filter('button.bouton-menu[aria-expanded="false"][aria-controls="navigation-principale"][data-menu-target="bouton"]'));
        self::assertCount(1, $crawler->filter('#navigation-principale[data-menu-target="panneau"]:not([hidden])'));
        self::assertCount(1, $crawler->filter('#navigation-principale nav[aria-label="Navigation principale"]'));
        self::assertCount(1, $crawler->filter('#navigation-principale form[role="search"]'));
    }

    public function testAucunStyleInlineDansLeGabarit(): void
    {
        $client = static::createClient();
        $this->creerCollections();

        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('header [style], footer [style]'));
    }
}
