<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** La marque « Sylphéa » est présente dans le `<title>` et l'en-tête de chaque page de la boutique (ADR 0006). */
final class MarqueSylpheaTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return iterable<string, array{string, bool}> */
    public static function pagesPubliques(): iterable
    {
        yield 'accueil' => ['/', false];
        yield 'catalogue' => ['/catalogue', false];
        yield 'panier' => ['/panier', false];
        yield 'connexion' => ['/connexion', false];
        yield 'inscription' => ['/inscription', false];
        yield 'compte' => ['/compte', true];
        yield 'historique des commandes' => ['/compte/commandes', true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pagesPubliques')]
    public function testLaMarqueApparaitDansLeTitreEtLEnTete(string $url, bool $connecte): void
    {
        $client = static::createClient();
        if ($connecte) {
            $client->loginUser(UserFactory::createOne());
        }

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Sylphéa');
        self::assertSelectorTextContains('header .marque', 'Sylphéa');
        self::assertSelectorTextNotContains('title', 'Flûtes Magiques');
    }

    public function testLaMarqueApparaitSurLaPageDeCommande(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['stock' => 5]);
        $client->request('GET', '/produit/'.$produit->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Sylphéa');
        self::assertSelectorTextContains('header .marque', 'Sylphéa');

        // Panier vide : /commande redirige vers /panier, qui porte lui aussi la marque.
        $client->request('GET', '/commande');
        $client->followRedirect();
        self::assertSelectorTextContains('title', 'Sylphéa');
    }

    public function testLaSignatureEstPresenteSurLAccueilEtLePiedDePageNommeLaBoutique(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('header .marque-signature', "L'art du souffle");
        self::assertStringContainsString('Sylphéa', $crawler->filter('footer')->text());
    }
}
