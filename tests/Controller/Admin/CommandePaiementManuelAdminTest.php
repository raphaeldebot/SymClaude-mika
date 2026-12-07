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

/** Paiement manuel (ADR 0005, décision 16) : mêmes effets qu'un paiement client, via PaiementService::confirmer(). */
final class CommandePaiementManuelAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function connexion(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function commande(OrderStatus $statut, \App\Entity\Product $produit, int $quantite = 2): Order
    {
        return OrderFactory::new()->avecLignes([[$produit, $quantite]], $statut)->create();
    }

    private function emailsEnFile(): int
    {
        return (int) $this->connexion()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    /** @return array<string, mixed> */
    private function ligneCommande(Order $commande): array
    {
        return $this->connexion()->fetchAssociative('SELECT * FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(\App\Entity\Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function confirmer(KernelBrowser $client, Order $commande): void
    {
        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/paiement-manuel');
        $client->submitForm('Confirmer');
    }

    public function testLePaiementManuelPaieDecrementeLeStockEtMetUnEmailEnFile(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
        $commande = $this->commande(OrderStatus::PendingPayment, $produit, 2);

        $this->confirmer($client, $commande);

        self::assertResponseStatusCodeSame(303);
        $ligne = $this->ligneCommande($commande);
        self::assertSame('paid', $ligne['status']);
        self::assertMatchesRegularExpression('/^MANUEL-[0-9a-f]{16}$/', (string) $ligne['payment_reference']);
        self::assertNotNull($ligne['paid_at'], 'La date de paiement doit être renseignée.');
        self::assertSame(3, $this->stock($produit), 'Le stock doit être décrémenté de la quantité commandée.');
        self::assertSame(1, $this->emailsEnFile(), 'Un email de confirmation doit être mis en file (outbox).');
    }

    public function testLeRejeuDuPaiementManuelNeChangeRien(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
        $commande = $this->commande(OrderStatus::PendingPayment, $produit, 2);

        $this->confirmer($client, $commande);
        $referenceInitiale = $this->ligneCommande($commande)['payment_reference'];

        // Rejeu direct par POST sur la route (formulaire valide de nouveau).
        $this->confirmer($client, $commande);

        $ligne = $this->ligneCommande($commande);
        self::assertSame('paid', $ligne['status']);
        self::assertSame($referenceInitiale, $ligne['payment_reference'], 'La référence ne doit pas être remplacée.');
        self::assertSame(3, $this->stock($produit), 'Le stock ne doit être décrémenté qu\'une fois.');
        self::assertSame(1, $this->emailsEnFile(), 'Un seul email doit être en file.');
    }

    public function testPaiementManuelAvecStockInsuffisantNeChangeRien(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 1, 'priceInCents' => 1500]);
        $commande = $this->commande(OrderStatus::PendingPayment, $produit, 2);

        $this->confirmer($client, $commande);

        $ligne = $this->ligneCommande($commande);
        self::assertSame('pending_payment', $ligne['status']);
        self::assertNull($ligne['payment_reference']);
        self::assertSame(1, $this->stock($produit), 'Le stock doit rester inchangé.');
        self::assertSame(0, $this->emailsEnFile(), 'Aucun email sans paiement.');
    }

    public function testPaiementManuelSurUneCommandeDejaExpedieeNeChangeRien(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commande(OrderStatus::Shipped, $produit, 1);

        $this->confirmer($client, $commande);

        self::assertSame('shipped', $this->ligneCommande($commande)['status']);
        self::assertSame(5, $this->stock($produit));
    }
}
