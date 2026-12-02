<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\PrixExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrixExtensionTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function montants(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield 'cinq centimes' => [5, "0,05\u{00A0}€"];
        yield 'un euro' => [100, "1,00\u{00A0}€"];
        yield '19,99' => [1999, "19,99\u{00A0}€"];
        yield '1 499,00' => [149900, "1\u{202F}499,00\u{00A0}€"];
        yield 'négatif' => [-250, "-2,50\u{00A0}€"];
    }

    #[DataProvider('montants')]
    public function testFormatage(int $centimes, string $attendu): void
    {
        self::assertSame($attendu, (new PrixExtension())->formaterPrix($centimes));
    }
}
