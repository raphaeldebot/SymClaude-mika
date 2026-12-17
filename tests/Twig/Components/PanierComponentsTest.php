<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartCounterComponent;
use App\Twig\Components\CartLiveComponent;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Un même client (donc une même session) est partagé entre les composants d'un test. */
final class PanierComponentsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testAjouterEmetUnEvenementEtRemplitLePanier(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 2500]);
        $id = $produit->getId()->toRfc4122();

        $bouton = $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $id], $client);
        $bouton->set('quantite', 2)->call('ajouter');

        self::assertStringContainsString('Ajouté au panier', $bouton->render()->toString());
        $this->assertComponentEmitEvent($bouton, 'panier:modifie');

        $panier = $this->createLiveComponent(CartLiveComponent::class, [], $client);
        self::assertStringContainsString("50,00\u{00A0}€", $panier->render()->toString());
    }

    public function testRuptureBoutonDesactive(): void
    {
        static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $html = $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122()])
            ->render()->toString();

        self::assertStringContainsString('Rupture de stock', $html);
        self::assertStringContainsString('disabled', $html);
    }

    public function testPanierLiveActionsEtCompteur(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1000, 'name' => 'Pipeau test']);
        $id = $produit->getId()->toRfc4122();

        $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $id], $client)->call('ajouter');

        $panier = $this->createLiveComponent(CartLiveComponent::class, [], $client);
        self::assertStringContainsString('Pipeau test', $panier->render()->toString());

        $panier->call('incrementer', ['id' => $id]);
        self::assertStringContainsString("20,00\u{00A0}€", $panier->render()->toString());

        $panier->call('decrementer', ['id' => $id]);
        self::assertStringContainsString("10,00\u{00A0}€", $panier->render()->toString());

        $panier->call('vider');
        self::assertStringContainsString('Votre panier est vide', $panier->render()->toString());

        $compteur = $this->createLiveComponent(CartCounterComponent::class, [], $client);
        self::assertStringNotContainsString('badge', $compteur->render()->toString());
    }

    public function testCompteurAfficheLeNombreDArticles(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);

        $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122()], $client)
            ->set('quantite', 3)->call('ajouter');

        $compteur = $this->createLiveComponent(CartCounterComponent::class, [], $client);
        self::assertMatchesRegularExpression('/badge[^>]*>3</', $compteur->render()->toString());
    }

    public function testAjoutReussiAfficheUneCocheDansLeBoutonCompact(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $id = $produit->getId()->toRfc4122();

        $bouton = $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $id, 'compact' => true], $client);
        self::assertStringNotContainsString('ajout-reussi', $bouton->render()->toString());

        $bouton->call('ajouter');

        self::assertStringContainsString('class="ajout-reussi"', $bouton->render()->toString());
    }

    public function testRuptureCompacteMentionneLaRuptureAvantLeBouton(): void
    {
        static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $html = $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122(), 'compact' => true])
            ->render()->toString();

        self::assertLessThan(strpos($html, '<button'), strpos($html, 'Rupture de stock'));
    }
}
