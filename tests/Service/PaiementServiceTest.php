<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\PaiementImpossibleException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\PaiementService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaiementServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): PaiementService
    {
        return self::getContainer()->get(PaiementService::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function emailsEnFile(): int
    {
        return (int) $this->connexion()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    private function statutEnBase(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    /** @param list<array{Product, int}> $lignes */
    private function creer(array $lignes): Order
    {
        return OrderFactory::new()->avecLignes($lignes, OrderStatus::PendingPayment)->create();
    }

    public function testConfirmerPayeDecrementeLeStockEtMetLEmailEnFile(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 2000]);
        $commande = $this->creer([[$produit, 2]]);

        $this->service()->confirmer($commande, 'FAKE-0001');

        self::assertSame(OrderStatus::Paid, $commande->getStatus());
        self::assertSame('FAKE-0001', $commande->getPaymentReference());
        self::assertNotNull($commande->getPaidAt());
        self::assertSame(3, $this->stockEnBase($produit));
        self::assertSame('paid', $this->statutEnBase($commande));
        self::assertSame(1, $this->emailsEnFile());
    }

    public function testConfirmerEstIdempotentPourLaMemeReference(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creer([[$produit, 2]]);

        $this->service()->confirmer($commande, 'FAKE-0002');
        $this->service()->confirmer($commande, 'FAKE-0002');

        self::assertSame(3, $this->stockEnBase($produit), 'Le stock n\'est décrémenté qu\'une fois.');
        self::assertSame(1, $this->emailsEnFile(), 'Un seul email est mis en file.');
    }

    public function testConfirmerRefuseUneAutreReferenceSurUneCommandeDejaPayee(): void
    {
        self::bootKernel();
        $commande = $this->creer([[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->service()->confirmer($commande, 'FAKE-0003');

        $this->expectException(PaiementImpossibleException::class);
        $this->service()->confirmer($commande, 'FAKE-0004');
    }

    public function testLaGardeBloqueUnStockInsuffisant(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = $this->creer([[$produit, 2]]);

        try {
            $this->service()->confirmer($commande, 'FAKE-0005');
            self::fail('Une PaiementImpossibleException était attendue.');
        } catch (PaiementImpossibleException $exception) {
            self::assertStringContainsString('stock', $exception->getMessage());
        }

        self::assertSame(1, $this->stockEnBase($produit));
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(0, $this->emailsEnFile());
    }

    public function testLaSurventeEstEviteeEtToutEstAnnule(): void
    {
        self::bootKernel();
        $produitA = ProductFactory::createOne(['stock' => 5]);
        $produitB = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creer([[$produitA, 1], [$produitB, 1]]);

        // Concurrent : le stock de B tombe à 0 en base, alors que l'entité chargée (donc la garde) voit encore 5.
        $this->connexion()->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$produitB->getId()->toBinary()]);

        try {
            $this->service()->confirmer($commande, 'FAKE-0006');
            self::fail('Une PaiementImpossibleException était attendue.');
        } catch (PaiementImpossibleException) {
        }

        self::assertSame(5, $this->stockEnBase($produitA), 'Le décrément de la ligne A est annulé (rollback).');
        self::assertSame(0, $this->stockEnBase($produitB));
        self::assertSame('pending_payment', $this->statutEnBase($commande));
        self::assertSame(0, $this->emailsEnFile(), 'Aucune confirmation sans paiement.');
    }

    public function testLaDernierePieceNeEstPayeeQueParUneSeuleCommande(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $premiere = $this->creer([[$produit, 1]]);
        $seconde = $this->creer([[$produit, 1]]);

        $this->service()->confirmer($premiere, 'FAKE-0010');

        try {
            $this->service()->confirmer($seconde, 'FAKE-0011');
            self::fail('Une PaiementImpossibleException était attendue.');
        } catch (PaiementImpossibleException) {
        }

        self::assertSame(0, $this->stockEnBase($produit));
        self::assertSame('paid', $this->statutEnBase($premiere));
        self::assertSame('pending_payment', $this->statutEnBase($seconde));
        self::assertSame(1, $this->emailsEnFile());
    }

    public function testAbandonnerAnnuleLaCommande(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->creer([[$produit, 1]]);

        $this->service()->abandonner($commande);
        $this->service()->abandonner($commande); // rejeu : sans effet

        self::assertSame('cancelled', $this->statutEnBase($commande));
        self::assertSame(5, $this->stockEnBase($produit));
    }

    public function testAbandonnerRefuseUneCommandePayee(): void
    {
        self::bootKernel();
        $commande = $this->creer([[ProductFactory::createOne(['stock' => 5]), 1]]);
        $this->service()->confirmer($commande, 'FAKE-0007');

        $this->expectException(PaiementImpossibleException::class);
        $this->service()->abandonner($commande);
    }

    public function testLeSubscriberExigeUneTransaction(): void
    {
        self::bootKernel();
        $commande = $this->creer([[ProductFactory::createOne(['stock' => 5]), 1]]);
        $commande->recordPayment('FAKE-0008');

        $this->expectException(\LogicException::class);
        // Hors PaiementService : aucune transaction active, l'effet de « pay » est refusé.
        self::getContainer()->get('state_machine.order_process')->apply($commande, 'pay');
    }
}

