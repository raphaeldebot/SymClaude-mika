<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\PaysLivraison;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaysLivraisonTest extends TestCase
{
    public function testLaBelgiqueEstLeSeulPaysLivreEtLePaysParDefaut(): void
    {
        self::assertSame(['BE'], PaysLivraison::valeurs());
        self::assertSame(PaysLivraison::Belgique, PaysLivraison::parDefaut());
    }

    public function testLibelleDeLaBelgique(): void
    {
        self::assertSame('Belgique', PaysLivraison::Belgique->libelle());
        self::assertSame('Belgium', PaysLivraison::Belgique->libelle('en'));
    }

    #[DataProvider('codesPostauxBelges')]
    public function testMotifCodePostalBelge(string $code, bool $attendu): void
    {
        self::assertSame($attendu, 1 === preg_match(PaysLivraison::Belgique->motifCodePostal(), $code), \sprintf('Code postal « %s »', $code));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function codesPostauxBelges(): iterable
    {
        yield 'quatre chiffres' => ['1000', true];
        yield 'trois chiffres' => ['100', false];
        yield 'cinq chiffres' => ['10000', false];
        yield 'lettres' => ['ABCD', false];
        yield 'vide' => ['', false];
    }

    public function testMotifHtmlEtExemple(): void
    {
        self::assertSame('\d{4}', PaysLivraison::Belgique->motifHtml());
        self::assertSame(1, preg_match(PaysLivraison::Belgique->motifCodePostal(), PaysLivraison::Belgique->exempleCodePostal()));
    }
}
