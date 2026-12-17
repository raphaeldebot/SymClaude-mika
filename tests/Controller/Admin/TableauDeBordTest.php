<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Tableau de bord d'administration (lot 11, ADR 0007, § 7). */
final class TableauDeBordTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    public function testUnVisiteurEstRedirigeEtUnClientRecoit403(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEtatVideSansErreur(): void
    {
        $client = $this->client();

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Aucune commande pour l\'instant.', $crawler->filter('#tdb-dernieres')->ancestors()->first()->text());
        self::assertStringContainsString('Aucun produit actif en rupture', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('Aucune vente simulée sur la période.', (string) $client->getResponse()->getContent());
        self::assertSelectorNotExists('svg.graphique-svg');
    }

    public function testIndicateursListesEtGraphiquesAvecDonneesReelles(): void
    {
        $client = $this->client();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina']);
        $enRupture = ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina en rupture', 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina presque épuisé', 'stock' => 2]);
        $vendu = ProductFactory::createOne(['category' => $categorie, 'priceInCents' => 2550, 'stock' => 20]);
        OrderFactory::new()->avecLignes([[$vendu, 2]], OrderStatus::Paid)->create();      // 5100 centimes
        OrderFactory::new()->avecLignes([[$vendu, 1]], OrderStatus::Shipped)->create();   // 2550 centimes
        OrderFactory::new()->avecLignes([[$vendu, 1]], OrderStatus::Refunded)->create();

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $cartes = $crawler->filter('.tdb-carte')->each(static fn (Crawler $n): string => preg_replace('/\s+/u', ' ', $n->text()));
        $texte = implode(' | ', $cartes);
        self::assertStringContainsString('Ventes simulées 76,50', $texte, 'Ventes simulées = payées + expédiées, en euros.');
        self::assertMatchesRegularExpression('/Ruptures 1 /', $texte);
        self::assertMatchesRegularExpression('/Stock faible 1 /', $texte);
        self::assertMatchesRegularExpression('/Payées à expédier 1 /', $texte);

        // Définitions écrites en clair.
        self::assertSelectorTextContains('.tdb-definitions', 'Produits actifs dont le stock est à 0');
        self::assertSelectorTextContains('.tdb-definitions', 'compris entre 1 et 3');

        // Listes.
        self::assertCount(3, $crawler->filter('#tdb-dernieres')->ancestors()->first()->filter('tbody tr'));
        self::assertSelectorExists('.badge-statut--paid');
        self::assertSelectorExists('.badge-statut--shipped');
        self::assertSelectorExists('.badge-statut--refunded');
        $reappro = $crawler->filter('#tdb-reappro')->ancestors()->first()->text();
        self::assertStringContainsString('Ocarina en rupture', $reappro);
        self::assertStringContainsString('Ocarina presque épuisé', $reappro);

        // Graphiques SVG accessibles avec tableau équivalent.
        self::assertCount(3, $crawler->filter('svg.graphique-svg[role="img"][aria-labelledby]'));
        self::assertCount(3, $crawler->filter('figure.graphique details table'));
        self::assertGreaterThan(0, $crawler->filter('svg rect.barre')->count());
        foreach ($crawler->filter('svg[aria-labelledby]')->each(static fn (Crawler $n): string => (string) $n->attr('aria-labelledby')) as $id) {
            self::assertSelectorExists('#'.$id);
        }
        self::assertNotNull($enRupture->getId());
    }

    public function testAucunAttributStyleNiScriptEnLigne(): void
    {
        $client = $this->client();
        ProductFactory::createOne(['stock' => 0]);

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $tableau = $crawler->filter('.tdb');
        self::assertCount(0, $tableau->filter('[style]'), 'Le tableau de bord ne doit contenir aucun attribut style (CSP).');
        self::assertCount(0, $tableau->filter('script'));
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', (string) $tableau->outerHtml());
    }

    public function testLesIndicateursOuvrentDesListesFiltreesDontLeNombreDeLignesCorrespond(): void
    {
        $client = $this->client();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(2, ['category' => $categorie, 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'stock' => 0, 'active' => false]);
        ProductFactory::createMany(3, ['category' => $categorie, 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'stock' => 8]);
        $produit = ProductFactory::createOne(['category' => $categorie, 'stock' => 30]);
        OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::PendingPayment)->create();
        UserFactory::createMany(2);

        $crawler = $client->request('GET', '/admin');
        $liens = [];
        foreach ($crawler->filter('a.tdb-carte')->each(static fn (Crawler $n): array => [preg_replace('/\s+/u', ' ', $n->filter('.tdb-carte-libelle')->text()), (string) $n->attr('href'), (int) $n->filter('.tdb-carte-valeur')->text()]) as [$libelle, $href, $valeur]) {
            $liens[$libelle] = [$href, $valeur];
        }

        // Valeur affichée => nombre de lignes de la liste filtrée.
        $attendus = ['Ruptures' => 2, 'Stock faible' => 3, 'Payées à expédier' => 2, 'En attente de paiement' => 1, 'Produits actifs' => 7, 'Produits' => 8, 'Clients' => 5, 'Commandes' => 3];
        foreach ($attendus as $libelle => $nombre) {
            self::assertArrayHasKey($libelle, $liens, $libelle);
            [$href, $valeur] = $liens[$libelle];
            self::assertSame($nombre, $valeur, sprintf('Valeur de « %s ».', $libelle));
            $liste = $client->request('GET', $href);
            self::assertResponseIsSuccessful(sprintf('La liste « %s » doit s\'ouvrir.', $libelle));
            self::assertCount($nombre, $liste->filter('table.datagrid tbody tr[data-id]'), sprintf('Lignes de la liste « %s ».', $libelle));
        }
    }

    public function testLesRaccourcisPointentVersLesBonnesPages(): void
    {
        $client = $this->client();

        $crawler = $client->request('GET', '/admin');

        $raccourcis = $crawler->filter('.tdb-raccourci')->each(static fn (Crawler $n): string => (string) $n->attr('href'));
        self::assertCount(3, $raccourcis);
        foreach ($raccourcis as $href) {
            $client->request('GET', $href);
            self::assertResponseIsSuccessful($href);
        }
    }
}
