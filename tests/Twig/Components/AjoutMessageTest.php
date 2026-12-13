<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Twig\Components\AddToCartButtonComponent;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Zone .ajout-message : région aria-live toujours présente, le message n'ajoute aucun nœud dans le flux. */
final class AjoutMessageTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testChaqueCarteContientLaZoneAriaLive(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(3, ['stock' => 5]);

        $crawler = $client->request('GET', '/catalogue');

        self::assertCount(3, $crawler->filter('.ajout-panier .ajout-message[aria-live="polite"]'));
        self::assertCount(0, $crawler->filter('.ajout-message p'), 'Aucun message avant action.');
    }

    public function testRuptureAussiPossedeLaZone(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['stock' => 0]);

        $crawler = $client->request('GET', '/catalogue');

        self::assertCount(1, $crawler->filter('.ajout-message[aria-live="polite"]'));
    }

    public function testAjoutLiveNAjouteQueLeContenuDeLaZoneExistante(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['stock' => 5]);

        $bouton = $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122(), 'compact' => true], $client);
        $avant = new Crawler($bouton->render()->toString());
        self::assertCount(1, $avant->filter('.ajout-message[aria-live="polite"]'));

        $bouton->call('ajouter');
        $apres = new Crawler($bouton->render()->toString());

        self::assertCount(1, $apres->filter('.ajout-message[aria-live="polite"]'), 'La zone existait déjà : elle ne doit pas être dupliquée.');
        self::assertSame(1, $apres->filter('.ajout-message > p.flash-success')->count(), 'Le message vit dans la zone existante.');
        self::assertSame(
            $avant->filter('.ajout-panier *')->count() + 1,
            $apres->filter('.ajout-panier *')->count(),
            'Seul le paragraphe du message s\'ajoute, dans la zone.',
        );
        self::assertSame(
            $avant->filter('.ajout-panier > *')->count(),
            $apres->filter('.ajout-panier > *')->count(),
            'Aucun nœud ne doit apparaître dans le flux, à côté de la zone.',
        );
    }
}
