<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\CatalogueQuery;
use App\Dto\CritereCatalogue;
use App\Enum\TriCatalogue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CritereCatalogueTest extends TestCase
{
    public function testValeursParDefaut(): void
    {
        $critere = new CritereCatalogue();

        self::assertNull($critere->categorie);
        self::assertNull($critere->q);
        self::assertSame(TriCatalogue::Nouveautes, $critere->tri);
        self::assertFalse($critere->enStock);
        self::assertFalse($critere->aUnFiltrePrix());
        self::assertSame(1, $critere->page);
    }

    public function testLaRechercheEstNettoyee(): void
    {
        self::assertSame('ocarina', (new CritereCatalogue(q: '  ocarina  '))->q);
        self::assertNull((new CritereCatalogue(q: '   '))->q);
    }

    public function testConstructionDepuisLaRequeteConvertitLesPrixEnCentimesEntiers(): void
    {
        $critere = CritereCatalogue::depuisRequete(new CatalogueQuery(page: 3, tri: TriCatalogue::Nom, enStock: true, q: ' flûte ', prixMin: '10', prixMax: '25,50'));

        self::assertSame(1000, $critere->prixMinEnCentimes);
        self::assertSame(2550, $critere->prixMaxEnCentimes);
        self::assertSame('flûte', $critere->q);
        self::assertSame(TriCatalogue::Nom, $critere->tri);
        self::assertTrue($critere->enStock);
        self::assertSame(3, $critere->page);
        self::assertTrue($critere->aUnFiltrePrix());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function critereInvalides(): iterable
    {
        yield 'page nulle' => [['page' => 0]];
        yield 'prix négatif' => [['prixMinEnCentimes' => -1]];
        yield 'prix trop haut' => [['prixMaxEnCentimes' => CatalogueQuery::PRIX_MAX_EN_CENTIMES + 1]];
        yield 'min supérieur au max' => [['prixMinEnCentimes' => 2000, 'prixMaxEnCentimes' => 1000]];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('critereInvalides')]
    public function testUnCritereIncoherentEstRefuse(array $arguments): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CritereCatalogue(...$arguments);
    }

    public function testBornesEgalesAcceptees(): void
    {
        self::assertSame(1000, (new CritereCatalogue(prixMinEnCentimes: 1000, prixMaxEnCentimes: 1000))->prixMinEnCentimes);
    }
}
