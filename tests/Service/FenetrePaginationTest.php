<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\FenetrePagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FenetrePaginationTest extends TestCase
{
    /** @return iterable<string, array{int, int, list<int|null>}> */
    public static function cas(): iterable
    {
        yield 'une seule page' => [1, 1, [1]];
        yield 'peu de pages : toutes affichées' => [2, 4, [1, 2, 3, 4]];
        yield 'début d\'une longue liste' => [1, 20, [1, 2, null, 20]];
        yield 'milieu' => [10, 20, [1, null, 9, 10, 11, null, 20]];
        yield 'fin' => [20, 20, [1, null, 19, 20]];
        yield 'une seule page masquée est affichée' => [4, 20, [1, 2, 3, 4, 5, null, 20]];
        yield 'page hors bornes ramenée dans la plage' => [99, 3, [1, 2, 3]];
    }

    /**
     * @param list<int|null> $attendu
     */
    #[DataProvider('cas')]
    public function testFenetre(int $courante, int $total, array $attendu): void
    {
        self::assertSame($attendu, FenetrePagination::calculer($courante, $total));
    }
}
