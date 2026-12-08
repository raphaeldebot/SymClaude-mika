<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\PaiementImpossibleException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\PaiementService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Snapshot des lignes relu en base après modification ou suppression du produit, et garde « pay » correspondante. */
final class SnapshotEtGardeIntegrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function commandeDe(Product $produit, int $quantite, OrderStatus $statut = OrderStatus::PendingPayment): Order
    {
        return OrderFactory::new()->avecLignes([[$produit, $quantite]], $statut)->create();
    }

    private function recharger(Order $commande): Order
    {
        $id = $commande->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id);
    }

    public function testLeSnapshotResteFigeApresModificationDuProduitEnBase(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['name' => 'Ocarina alto', 'priceInCents' => 4590, 'imageFilename' => 'alto.jpg', 'stock' => 5]);
        $commande = $this->commandeDe($produit, 3);

        $produit->setName('Nom modifié')->setPriceInCents(9999)->setImageFilename('autre.jpg');
        $this->em()->flush();

        $relue = $this->recharger($commande);
        $ligne = $relue->getItems()->first();

        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame('Ocarina alto', $ligne->getProductName());
        self::assertSame('alto.jpg', $ligne->getProductImage());
        self::assertSame(4590, $ligne->getUnitPriceInCents());
        self::assertSame(3 * 4590, $ligne->getLineTotalInCents());
        self::assertSame(3 * 4590, $relue->getTotalInCents(), 'Le total de la commande ne suit pas le nouveau prix.');
        self::assertSame('Nom modifié', $ligne->getProduct()?->getName());
    }

    public function testLaSuppressionDuProduitConserveLaLigneEtMetLeLienANull(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['name' => 'Pipeau en buis', 'priceInCents' => 1250, 'stock' => 5]);
        $commande = $this->commandeDe($produit, 2);

        $this->em()->remove($produit);
        $this->em()->flush();

        $ligne = $this->recharger($commande)->getItems()->first();

        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertNull($ligne->getProduct());
        self::assertSame('Pipeau en buis', $ligne->getProductName());
        self::assertSame(1250, $ligne->getUnitPriceInCents());
        self::assertSame(2500, $ligne->getLineTotalInCents());
    }

    public function testLaGardeBloquePayDontLeProduitAEteSupprime(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['name' => 'Pipeau en buis', 'stock' => 5]);
        $commande = $this->commandeDe($produit, 1);

        $this->em()->remove($produit);
        $this->em()->flush();
        $relue = $this->recharger($commande);

        $workflow = self::getContainer()->get('state_machine.order_process');
        self::assertInstanceOf(WorkflowInterface::class, $workflow);
        self::assertFalse($workflow->can($relue, 'pay'), 'Un article supprimé empêche le paiement.');
        $blocages = $workflow->buildTransitionBlockerList($relue, 'pay');
        self::assertSame('article_indisponible', iterator_to_array($blocages)[0]->getCode());

        $this->expectException(PaiementImpossibleException::class);
        self::getContainer()->get(PaiementService::class)->confirmer($relue, 'FAKE-SUPPR');
    }

    public function testLaGardeAutoriseLeStockExactementEgalALaQuantite(): void
    {
        self::bootKernel();
        $commande = $this->commandeDe(ProductFactory::createOne(['stock' => 3]), 3);

        self::assertTrue(self::getContainer()->get('state_machine.order_process')->can($commande, 'pay'));
    }

    public function testLaGardeBloqueUnStockInferieurALaQuantiteAvecLeBonCode(): void
    {
        self::bootKernel();
        $commande = $this->commandeDe(ProductFactory::createOne(['stock' => 2]), 3);

        $blocages = self::getContainer()->get('state_machine.order_process')->buildTransitionBlockerList($commande, 'pay');

        self::assertCount(1, $blocages);
        self::assertSame('stock_insuffisant', iterator_to_array($blocages)[0]->getCode());
    }

    public function testLesMontantsRestentDesEntiersSansArrondiFlottant(): void
    {
        self::bootKernel();
        $a = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 10]);
        $b = ProductFactory::createOne(['priceInCents' => 33, 'stock' => 10]);
        $c = ProductFactory::createOne(['priceInCents' => 1, 'stock' => 10]);
        $commande = OrderFactory::new()->avecLignes([[$a, 3], [$b, 7], [$c, 9]], OrderStatus::PendingPayment)->create();

        $relue = $this->recharger($commande);

        self::assertIsInt($relue->getTotalInCents());
        self::assertSame(1999 * 3 + 33 * 7 + 9, $relue->getTotalInCents());
        $somme = 0;
        foreach ($relue->getItems() as $ligne) {
            self::assertIsInt($ligne->getUnitPriceInCents());
            self::assertIsInt($ligne->getLineTotalInCents());
            $somme += $ligne->getLineTotalInCents();
        }
        self::assertSame($somme, $relue->getTotalInCents(), 'Le total est la somme exacte des lignes.');
    }
}
