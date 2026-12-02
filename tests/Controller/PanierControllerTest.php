<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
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

    public function testFicheProduitContientLeComposant(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="live"] button[data-live-action-param="ajouter"]');
    }
}
