<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\PaiementImpossibleException;
use App\Exception\TransitionImpossibleException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\Admin\CommandeAdminService;
use App\Service\PaiementService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Annulation, expédition, remboursement et paiement manuel au niveau du service (effets sur stock et statut). */
final class CommandeAdminServiceIntegrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): CommandeAdminService
    {
        return self::getContainer()->get(CommandeAdminService::class);
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function statut(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function emails(): int
    {
        return (int) $this->connexion()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    public function testParcoursPaiementManuelPuisExpedition(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]], OrderStatus::PendingPayment)->create();

        $this->service()->marquerPayee($commande);
        self::assertSame('paid', $this->statut($commande));
        self::assertStringStartsWith('MANUEL-', (string) $commande->getPaymentReference());
        self::assertSame(3, $this->stock($produit), 'Le paiement manuel décrémente le stock.');
        self::assertSame(1, $this->emails());

        $this->service()->appliquer($commande, 'ship');
        self::assertSame('shipped', $this->statut($commande));
        self::assertSame(3, $this->stock($produit));
    }

    public function testLePaiementManuelNePeutPasEtreRejouePourUneAutreReference(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::PendingPayment)->create();
        $this->service()->marquerPayee($commande);

        try {
            $this->service()->marquerPayee($commande);
            self::fail('Un second paiement manuel (autre référence) doit être refusé.');
        } catch (PaiementImpossibleException) {
        }

        self::assertSame(4, $this->stock($produit), 'Le stock n\'est décrémenté qu\'une fois.');
        self::assertSame(1, $this->emails());
    }

    public function testLePaiementManuelEstRefuseSurUneCommandeAnnulee(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Cancelled)->create();

        $this->expectException(PaiementImpossibleException::class);
        try {
            $this->service()->marquerPayee($commande);
        } finally {
            self::assertSame('cancelled', $this->statut($commande));
            self::assertSame(5, $this->stock($produit));
        }
    }

    public function testLeRemboursementNeRemetPasLeStockEnVente(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]], OrderStatus::PendingPayment)->create();
        $this->service()->marquerPayee($commande);
        self::assertSame(3, $this->stock($produit));

        $this->service()->appliquer($commande, 'refund');

        self::assertSame('refunded', $this->statut($commande));
        self::assertSame(3, $this->stock($produit), 'Aucune remise en stock automatique au remboursement (ADR 0001).');
    }

    public function testLAnnulationDUnePaiementEnAttenteNeToucheNiAuStockNiAuxEmails(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]], OrderStatus::PendingPayment)->create();

        $this->service()->appliquer($commande, 'cancel');

        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertSame(0, $this->emails());
    }

    public function testUneTransitionImpossibleLeveUneExceptionEtLaisseLeStatut(): void
    {
        self::bootKernel();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]], OrderStatus::PendingPayment)->create();

        try {
            $this->service()->appliquer($commande, 'ship');
            self::fail('ship depuis pending_payment doit être refusé.');
        } catch (TransitionImpossibleException) {
        }

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertFalse($this->service()->peutAppliquer($commande, 'ship'));
        self::assertTrue($this->service()->peutAppliquer($commande, 'cancel'));
        self::assertFalse($this->service()->peutAppliquer($commande, 'pay'), 'pay n\'est jamais proposé à l\'administration.');
    }

    public function testLePaiementDeLaDernierePieceParLAdminPuisParLeClientEstRefuse(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $premiere = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::PendingPayment)->create();
        $seconde = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::PendingPayment)->create();

        $this->service()->marquerPayee($premiere);

        try {
            self::getContainer()->get(PaiementService::class)->confirmer($seconde, 'FAKE-DERNIERE');
            self::fail('La dernière pièce est déjà vendue.');
        } catch (PaiementImpossibleException) {
        }

        self::assertSame(0, $this->stock($produit));
        self::assertSame('pending_payment', $this->statut($seconde));
    }
}
