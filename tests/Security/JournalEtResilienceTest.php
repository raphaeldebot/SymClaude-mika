<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\PaiementImpossibleException;
use App\Exception\TransitionImpossibleException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Service\Admin\CommandeAdminService;
use App\Service\Admin\StockService;
use App\Service\PaiementService;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Journal d'audit du canal « admin », garde de quantité du stock et traduction des interblocages (RetryableException). */
final class JournalEtResilienceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function interblocage(): DeadlockException
    {
        $pilote = new class('Interblocage simulé') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return '40001';
            }
        };

        return new DeadlockException($pilote, null);
    }

    private function loggerDeTest(): array
    {
        $handler = new TestHandler();

        return [new Logger('admin', [$handler]), $handler];
    }

    private function securitePour(User $administrateur): Security
    {
        $securite = $this->createStub(Security::class);
        $securite->method('getUser')->willReturn($administrateur);

        return $securite;
    }

    public function testLeJournalDuStockContientLeContenuAttendu(): void
    {
        self::bootKernel();
        $administrateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        [$logger, $handler] = $this->loggerDeTest();

        $service = new StockService(
            self::getContainer()->get(ProductRepository::class),
            self::getContainer()->get(EntityManagerInterface::class),
            $logger,
            $this->securitePour($administrateur),
        );
        $service->ajuster($produit, 3, 'Réassort');

        self::assertCount(1, $handler->getRecords());
        $enregistrement = $handler->getRecords()[0];
        self::assertSame('Stock ajusté par l\'administration.', $enregistrement->message);
        self::assertSame($produit->getId()->toRfc4122(), $enregistrement->context['produit']);
        self::assertSame(3, $enregistrement->context['delta']);
        self::assertSame('Réassort', $enregistrement->context['motif']);
        self::assertSame($administrateur->getId()->toRfc4122(), $enregistrement->context['administrateur']);
        self::assertSame(8, $enregistrement->context['nouveauStock']);
    }

    public function testLeJournalDesTransitionsContientLeContenuAttendu(): void
    {
        self::bootKernel();
        $administrateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();
        [$logger, $handler] = $this->loggerDeTest();

        $service = new CommandeAdminService(
            self::getContainer()->get(EntityManagerInterface::class),
            self::getContainer()->get('state_machine.order_process'),
            self::getContainer()->get(PaiementService::class),
            $logger,
            $this->securitePour($administrateur),
        );
        $service->appliquer($commande, 'ship');

        self::assertCount(1, $handler->getRecords());
        $enregistrement = $handler->getRecords()[0];
        self::assertSame('ship', $enregistrement->context['transition']);
        self::assertSame($administrateur->getId()->toRfc4122(), $enregistrement->context['administrateur']);
        self::assertSame($commande->getId()->toRfc4122(), $enregistrement->context['commande']);
        self::assertSame('paid', $enregistrement->context['ancienStatut']);
        self::assertSame('shipped', $enregistrement->context['nouveauStatut']);
    }

    #[DataProvider('quantitesInvalides')]
    public function testAugmenterStockRefuseUneQuantiteNonPositive(int $quantite): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 5]);

        $this->expectException(\InvalidArgumentException::class);
        self::getContainer()->get(ProductRepository::class)->augmenterStock($produit->getId(), $quantite);
    }

    /** @return iterable<string, array{int}> */
    public static function quantitesInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'négative' => [-3];
    }

    public function testPaiementServiceTraduitUnInterblocage(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willThrowException($this->interblocage());
        $service = new PaiementService(
            $this->createStub(\App\Payment\PaymentGatewayInterface::class),
            $em,
            $this->createStub(WorkflowInterface::class),
            $this->createStub(LoggerInterface::class),
        );

        try {
            $service->confirmer((new \ReflectionClass(Order::class))->newInstanceWithoutConstructor(), 'REF');
            self::fail('Une PaiementImpossibleException était attendue.');
        } catch (PaiementImpossibleException $e) {
            self::assertInstanceOf(DeadlockException::class, $e->getPrevious());
            self::assertStringContainsString('réessayez', $e->getMessage());
        }
    }

    public function testCommandeAdminServiceTraduitUnInterblocage(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willThrowException($this->interblocage());
        $service = new CommandeAdminService(
            $em,
            $this->createStub(WorkflowInterface::class),
            (new \ReflectionClass(PaiementService::class))->newInstanceWithoutConstructor(),
            $this->createStub(LoggerInterface::class),
            $this->createStub(Security::class),
        );

        try {
            $service->appliquer((new \ReflectionClass(Order::class))->newInstanceWithoutConstructor(), 'ship');
            self::fail('Une TransitionImpossibleException était attendue.');
        } catch (TransitionImpossibleException $e) {
            self::assertInstanceOf(DeadlockException::class, $e->getPrevious());
            self::assertStringContainsString('réessayez', $e->getMessage());
        }
    }
}
