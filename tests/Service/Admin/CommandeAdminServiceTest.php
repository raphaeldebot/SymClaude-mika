<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Entity\Order;
use App\Service\Admin\CommandeAdminService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandeAdminServiceTest extends TestCase
{
    #[DataProvider('transitionsInterdites')]
    public function testLaListeBlancheRefuseCheckoutEtPay(string $transition): void
    {
        $service = new CommandeAdminService(
            $this->createStub(\Doctrine\ORM\EntityManagerInterface::class),
            $this->createStub(\Symfony\Component\Workflow\WorkflowInterface::class),
            (new \ReflectionClass(\App\Service\PaiementService::class))->newInstanceWithoutConstructor(),
            $this->createStub(\Psr\Log\LoggerInterface::class),
            $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $service->appliquer((new \ReflectionClass(Order::class))->newInstanceWithoutConstructor(), $transition);
    }

    /** @return iterable<string, array{string}> */
    public static function transitionsInterdites(): iterable
    {
        yield 'checkout' => ['checkout'];
        yield 'pay' => ['pay'];
        yield 'inconnue' => ['autre'];
    }
}
