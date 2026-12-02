<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Garde-fou (ADR 0002) : le statut d'une commande ne change que par le workflow. */
final class NoDirectSetStatusTest extends TestCase
{
    public function testAucunAppelDirectASetStatusHorsDeOrder(): void
    {
        $fichiers = (new Finder())->files()->in(__DIR__.'/../../src')->name('*.php')->notName('Order.php');

        $fautifs = [];
        foreach ($fichiers as $fichier) {
            if (str_contains($fichier->getContents(), '->setStatus(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'setStatus() est réservé au marking store : utiliser le workflow order_process.');
    }
}
