<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Garde-fous de l'ADR 0005 : stock modifié par requête relative seulement, transitions par les services. */
final class AdminGardeFousTest extends TestCase
{
    /** @return list<string> */
    private function fichiersContenant(string $motif, string $sousDossier = ''): array
    {
        $fautifs = [];
        foreach ((new Finder())->files()->in(__DIR__.'/../../src/'.$sousDossier)->name('*.php') as $fichier) {
            if (str_contains($fichier->getContents(), $motif)) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        return $fautifs;
    }

    public function testAucunSetStockDansSrc(): void
    {
        self::assertSame([], $this->fichiersContenant('->setStock('), 'Le stock ne se modifie que par requêtes relatives (ADR 0005, décision 10).');
    }

    public function testAucunApplyDansLesControleurs(): void
    {
        self::assertSame([], $this->fichiersContenant('->apply(', 'Controller'), 'Les transitions passent par un service (CommandeAdminService, PaiementService).');
    }
}
