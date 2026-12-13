<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : le compteur de l'en-tête (rendu avant le panier) purgeait le panier et faisait
 * disparaître l'avertissement de stock avant que /panier ne l'affiche.
 */
final class PanierAvertissementsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testAvertissementDeStockToujoursVisibleSurLaPageDuPanierPuisConsomme(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ocarina fragile', 'stock' => 5]);

        $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122()], $client)
            ->set('quantite', 5)->call('ajouter');

        // Le stock baisse après l'ajout.
        static::getContainer()->get('doctrine')->getManager()->getConnection()->executeStatement('UPDATE product SET stock = 2');

        $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.zone-panier, main', 'La quantité de « Ocarina fragile » a été ramenée à 2');
        self::assertSelectorTextContains('.compteur-panier .badge', '2');

        $client->request('GET', '/panier');
        self::assertSelectorTextNotContains('main', 'a été ramenée', 'L\'avertissement doit disparaître une fois affiché.');
    }
}
