<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CompteCommandesControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function commande(User $client, string $depuis = 'now', OrderStatus $statut = OrderStatus::PendingPayment, ?Product $produit = null): Order
    {
        return OrderFactory::new()
            ->avecLignes([[$produit ?? ProductFactory::createOne(['priceInCents' => 1250]), 2]], $statut)
            // Pas de mutateur sur createdAt : on date la commande par réflexion (test uniquement).
            ->afterInstantiate(static function (Order $commande) use ($depuis): void {
                (new \ReflectionProperty(Order::class, 'createdAt'))->setValue($commande, new \DateTimeImmutable($depuis));
            })
            ->create(['user' => $client]);
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/compte/commandes');

        self::assertResponseRedirects('/connexion');
    }

    public function testHistoriqueVide(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', "Vous n'avez pas encore passé de commande.");
    }

    public function testHistoriqueNeContientQueSesCommandesHorsPanier(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $this->commande($moi);
        $this->commande($moi, statut: OrderStatus::Paid);
        $this->commande($moi, statut: OrderStatus::Cart);
        $this->commande($autre);
        $this->commande($autre);

        $client->loginUser($moi);
        $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.tableau-commandes tbody tr');
        self::assertSelectorTextContains('.tableau-commandes', "25,00\u{00A0}€", 'Total de 2 x 12,50 €.');
    }

    public function testOrdreDecroissantEtPagination(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $ids = [];
        for ($i = 12; $i >= 1; --$i) { // la plus ancienne en premier
            $ids[$i] = $this->commande($moi, \sprintf('-%d days', $i))->getId()->toRfc4122();
        }
        // $ids[1] = la plus récente (hier), $ids[12] = la plus ancienne.

        $client->loginUser($moi);
        $crawler = $client->request('GET', '/compte/commandes');

        self::assertSelectorCount(10, '.tableau-commandes tbody tr');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');
        $liens = $crawler->filter('.tableau-commandes tbody tr a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertSame('/compte/commandes/'.$ids[1], $liens[0], 'La commande la plus récente vient en premier.');
        self::assertSame('/compte/commandes/'.$ids[10], $liens[9]);

        $crawler = $client->request('GET', '/compte/commandes?page=2');
        self::assertSelectorCount(2, '.tableau-commandes tbody tr');
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 2');
        $liens = $crawler->filter('.tableau-commandes tbody tr a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertSame('/compte/commandes/'.$ids[11], $liens[0]);
        self::assertSame('/compte/commandes/'.$ids[12], $liens[1]);
    }

    public function testPageInvalideRefusee(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/compte/commandes?page=0');

        self::assertResponseStatusCodeSame(404, 'Une page non positive est refusée par #[MapQueryString] (constat : 404).');
    }

    public function testPageGigantesqueRefusee(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/compte/commandes?page=9223372036854775807');

        self::assertResponseStatusCodeSame(404);
    }

    public function testHistoriqueAvecProduitSupprime(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Ocarina disparu']);
        $commande = $this->commande($moi, produit: $produit);
        static::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);

        $client->loginUser($moi);
        $client->request('GET', '/compte/commandes');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.tableau-commandes tbody tr');

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ocarina disparu');
    }

    public function testLeCompteAfficheLesTroisDernieresCommandes(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        for ($i = 5; $i >= 1; --$i) {
            $this->commande($moi, \sprintf('-%d days', $i));
        }
        $client->loginUser($moi);
        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '.tableau-commandes tbody tr');
    }

    public function testDetailDeMaCommande(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Ocarina détaillé', 'priceInCents' => 1250]);
        $commande = $this->commande($moi, produit: $produit);

        $client->loginUser($moi);
        $client->request('GET', '/compte/commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ocarina détaillé');
        self::assertSelectorTextContains('body', 'Belgique');
        self::assertSelectorTextContains('.recap-panier', "25,00\u{00A0}€");
    }

    public function testCommandeDUnAutreClientRenvoie404(): void
    {
        $client = static::createClient();
        $autre = UserFactory::createOne();
        $commandeDAutrui = $this->commande($autre);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/compte/commandes/'.$commandeDAutrui->getId());

        self::assertResponseStatusCodeSame(404);
    }

    public function testCommandeInconnueRenvoie404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/compte/commandes/019a0000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne());
        $client->request('GET', '/compte/commandes/'.$commande->getId());

        self::assertResponseRedirects('/connexion');
    }
}
