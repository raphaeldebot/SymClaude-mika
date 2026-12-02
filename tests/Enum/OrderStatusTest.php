<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function testSixCasSansConstante(): void
    {
        self::assertCount(6, OrderStatus::cases());
        $constantes = array_filter(
            (new \ReflectionEnum(OrderStatus::class))->getReflectionConstants(),
            static fn (\ReflectionClassConstant $c): bool => !$c->isEnumCase(),
        );
        self::assertSame([], array_values($constantes));
    }

    public function testValeurs(): void
    {
        self::assertSame('pending_payment', OrderStatus::PendingPayment->value);
    }
}
