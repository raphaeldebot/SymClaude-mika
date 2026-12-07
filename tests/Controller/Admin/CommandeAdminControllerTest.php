<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CommandeAdminControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function commande(OrderStatus $statut, int $stock = 5): Order
    {
        return OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['stock' => $stock, 'priceInCents' => 1500]), 2]], $statut)
            ->create();
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    public function testLeGetDeConfirmationNAPasDEffet(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');

        self::assertResponseIsSuccessful();
        self::assertSame('paid', $this->statut($commande));
    }

    public function testExpedierUneCommandePayee(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');
        $client->submitForm('Confirmer');

        self::assertResponseStatusCodeSame(303);
        self::assertSame('shipped', $this->statut($commande));
    }

    public function testExpedierDepuisAttenteDePaiementEstRefuse(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::PendingPayment);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');
        $client->submitForm('Confirmer');

        self::assertResponseStatusCodeSame(303);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testTransitionInconnueRepond404(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/pay');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPostSansJetonCsrfNEstPasApplique(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('POST', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship', ['confirmation' => ['confirmer' => '']]);

        self::assertSame('paid', $this->statut($commande));
    }

    public function testPaiementManuel(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::PendingPayment, 5);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/paiement-manuel');
        $client->submitForm('Confirmer');

        self::assertResponseStatusCodeSame(303);
        self::assertSame('paid', $this->statut($commande));
        $reference = (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT payment_reference FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
        self::assertMatchesRegularExpression('/^MANUEL-[0-9a-f]{16}$/', $reference);
    }

    public function testPaiementManuelAvecStockInsuffisantEstRefuse(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::PendingPayment, 1);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/paiement-manuel');
        $client->submitForm('Confirmer');

        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testUnSimpleUtilisateurEstRefuse(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');

        self::assertResponseStatusCodeSame(403);
    }
}
