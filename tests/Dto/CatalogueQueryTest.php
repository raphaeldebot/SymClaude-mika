<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\CatalogueQuery;
use App\Enum\TriCatalogue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Nettoyage et validation du paramètre de recherche `q` (aucune base de données). */
final class CatalogueQueryTest extends KernelTestCase
{
    /** @return iterable<string, array{?string, ?string}> */
    public static function recherches(): iterable
    {
        yield 'absente' => [null, null];
        yield 'vide' => ['', null];
        yield 'espaces seuls' => ["   \t ", null];
        yield 'espaces de bord retirés' => ['  ocarina  ', 'ocarina'];
        yield 'espaces internes conservés' => ['ocarina  en do', 'ocarina  en do'];
    }

    #[DataProvider('recherches')]
    public function testLaRechercheEstNettoyee(?string $saisie, ?string $attendu): void
    {
        self::assertSame($attendu, (new CatalogueQuery(q: $saisie))->q);
    }

    public function testRechercheLongueRefusee(): void
    {
        self::bootKernel();
        /** @var ValidatorInterface $validateur */
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        self::assertCount(0, $validateur->validate(new CatalogueQuery(q: str_repeat('a', 80))));
        $violations = $validateur->validate(new CatalogueQuery(q: str_repeat('a', 81)));
        self::assertCount(1, $violations);
        self::assertSame('q', $violations[0]->getPropertyPath());
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function prix(): iterable
    {
        yield 'entier' => ['25', 2500];
        yield 'zéro' => ['0', 0];
        yield 'une décimale' => ['25.5', 2550];
        yield 'virgule' => ['25,50', 2550];
        yield 'deux décimales' => ['19.99', 1999];
        yield 'centimes seuls' => ['0.07', 7];
        yield 'piège flottant' => ['0.29', 29];
        yield 'borne haute' => ['100000', 10_000_000];
        yield 'trois décimales' => ['1.234', null];
        yield 'négatif' => ['-1', null];
        yield 'texte' => ['abc', null];
        yield 'exponentielle' => ['1e2', null];
        yield 'point seul' => ['.5', null];
        yield 'sans décimale après le point' => ['5.', null];
        yield 'saut de ligne' => ["5\n", null];
        yield 'trop long' => ['123456789', null];
    }

    #[DataProvider('prix')]
    public function testConversionEnCentimes(string $saisie, ?int $attendu): void
    {
        self::assertSame($attendu, CatalogueQuery::convertirEnCentimes($saisie));
    }

    public function testPrixNettoyesEtConvertis(): void
    {
        $requete = new CatalogueQuery(prixMin: ' 10 ', prixMax: '');
        self::assertSame('10', $requete->prixMin);
        self::assertNull($requete->prixMax);
        self::assertSame(1000, $requete->prixMinEnCentimes());
        self::assertNull($requete->prixMaxEnCentimes());
        self::assertTrue($requete->estFiltre());
        self::assertFalse((new CatalogueQuery(prixMin: '', prixMax: '  '))->estFiltre());
    }

    public function testValidationDesPrix(): void
    {
        self::bootKernel();
        /** @var ValidatorInterface $validateur */
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        self::assertCount(0, $validateur->validate(new CatalogueQuery(prixMin: '10', prixMax: '10')));
        self::assertCount(0, $validateur->validate(new CatalogueQuery(prixMax: '100000')));
        self::assertCount(1, $validateur->validate(new CatalogueQuery(prixMax: '100000.01')));
        self::assertCount(1, $validateur->validate(new CatalogueQuery(prixMin: 'abc')));
        self::assertCount(2, $validateur->validate(new CatalogueQuery(prixMin: 'a', prixMax: 'b')));

        $violations = $validateur->validate(new CatalogueQuery(prixMin: '20', prixMax: '10.99'));
        self::assertCount(1, $violations);
        self::assertSame('prixMin', $violations[0]->getPropertyPath());
    }

    public function testEstFiltre(): void
    {
        self::assertFalse((new CatalogueQuery(page: 3))->estFiltre());
        self::assertTrue((new CatalogueQuery(q: 'do'))->estFiltre());
        self::assertTrue((new CatalogueQuery(enStock: true))->estFiltre());
        self::assertTrue((new CatalogueQuery(tri: TriCatalogue::Nom))->estFiltre());
    }
}
