<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Product;
use App\Factory\ProductFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Page /panier : état vide illustré, récapitulatif distinct, avertissements de rupture et de plafond. */
final class PanierAffichageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function ajouter(KernelBrowser $client, Product $produit): void
    {
        $crawler = $client->request('GET', '/produit/'.$produit->getId());
        $composant = $crawler->filter('[data-live-name-value="AddToCartButton"]');
        $client->request(
            'POST',
            $composant->attr('data-live-url-value').'/ajouter',
            ['data' => json_encode([
                'props' => json_decode((string) $composant->attr('data-live-props-value'), true, 512, \JSON_THROW_ON_ERROR),
                'updated' => [],
                'args' => [],
            ], \JSON_THROW_ON_ERROR)],
            [],
            ['HTTP_ACCEPT' => 'application/vnd.live-component+html', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        );
        self::assertResponseIsSuccessful();
    }

    public function testEtatVideIllustreAvecLienCatalogue(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextContains('.panier-vide', 'Votre panier est vide');
        self::assertCount(1, $crawler->filter('.panier-vide svg[aria-hidden="true"]'));
        self::assertCount(1, $crawler->filter('.panier-vide a[href="/catalogue"]'));
        self::assertSelectorNotExists('.recap-panier');
    }

    public function testRecapitulatifDistinctEtActions(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina panier', 'priceInCents' => 2500, 'stock' => 5]);
        $this->ajouter($client, $produit);

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.lignes-panier > .ligne-panier'));
        $recap = $crawler->filter('.recap-panier');
        self::assertCount(1, $recap);
        self::assertStringContainsString("25,00\u{00A0}€", $recap->text());
        self::assertStringContainsString('Livraison en Belgique', $recap->text());
        self::assertSame('Passer la commande', trim($recap->filter('a[href="/commande"]')->text()));
        self::assertSame('Continuer mes achats', trim($recap->filter('a[href="/catalogue"]')->text()));
        self::assertCount(0, $crawler->filter('.lignes-panier .recap-panier'), 'Le récapitulatif est distinct de la liste.');
        // Boutons de quantité accessibles (libellé contenant le nom du produit) et commandes Live (aucun fetch manuel).
        self::assertSelectorExists('.ligne-quantite button[aria-label="Augmenter la quantité de Ocarina panier"]');
        self::assertSelectorExists('.ligne-panier button[data-live-action-param="retirer"][aria-label*="Ocarina panier"]');

        $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)));
    }

    public function testRuptureSurvenueApresAjoutEstAnnoncee(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina épuisé après coup', 'stock' => 5]);
        $this->ajouter($client, $produit);

        static::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$produit->getId()->toBinary()]);

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        $avertissement = $crawler->filter('.avertissement-panier[role="alert"]');
        self::assertCount(1, $avertissement);
        self::assertStringContainsString('rupture de stock', $avertissement->text());
        self::assertSelectorExists('.panier-vide');
    }

    public function testPlafondDeStockSignaleSurLaLigne(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->ajouter($client, $produit);
        $this->ajouter($client, $produit);

        $crawler = $client->request('GET', '/panier');

        self::assertStringContainsString('Quantité maximale atteinte', $crawler->filter('.ligne-panier')->text());
        self::assertSelectorExists('.ligne-quantite button[data-live-action-param="incrementer"][disabled]');
    }
}
