<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PanierControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testPanierVide(): void
    {
        $client = static::createClient();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Votre panier est vide');
    }

    /**
     * Non-régression : un visiteur anonyme (sans cookie de session) ajoute un produit par la vraie
     * requête HTTP du composant Live ; la réponse doit créer la session et poser le cookie,
     * et la page /panier, appelée ensuite avec ce cookie, doit afficher le produit.
     */
    public function testVisiteurAnonymeAjouteUnProduitPuisLeRetrouveDansLePanier(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina témoin', 'stock' => 5]);

        $this->ajouterParLeComposantLive($client, '/produit/'.$produit->getId());

        self::assertNotNull($client->getCookieJar()->get('MOCKSESSID'), 'La réponse de l\'action Live doit poser le cookie de session.');

        $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.ligne-panier', 'Ocarina témoin');
        self::assertSelectorTextNotContains('body', 'Votre panier est vide');
        self::assertSelectorTextContains('.compteur-panier .badge', '1');
    }

    public function testClientConnecteAjouteUnProduitPuisLeRetrouveDansLePanier(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['name' => 'Pipeau témoin', 'stock' => 5]);

        $this->ajouterParLeComposantLive($client, '/produit/'.$produit->getId());

        $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.ligne-panier', 'Pipeau témoin');
        self::assertSelectorTextContains('.compteur-panier .badge', '1');
    }

    /** Rejoue la requête envoyée par le navigateur au clic sur « Ajouter au panier ». */
    private function ajouterParLeComposantLive(KernelBrowser $client, string $urlFiche): void
    {
        $crawler = $client->request('GET', $urlFiche);
        self::assertResponseIsSuccessful();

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
        self::assertStringContainsString('Ajouté au panier', (string) $client->getResponse()->getContent());
    }

    public function testFicheProduitContientLeComposant(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="live"] button[data-live-action-param="ajouter"]');
    }
}
