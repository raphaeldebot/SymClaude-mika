<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\PostalAddress;
use PHPUnit\Framework\TestCase;

final class PostalAddressTest extends TestCase
{
    public function testLesEspacesSuperfluxSontRetires(): void
    {
        $adresse = new PostalAddress("  Ada Lovelace \t", "  12 rue des Flûtes ", '  Bte 3 ', ' 1000 ', "  Bruxelles\n", ' BE ');

        self::assertSame('Ada Lovelace', $adresse->getRecipientName());
        self::assertSame('12 rue des Flûtes', $adresse->getLine1());
        self::assertSame('Bte 3', $adresse->getLine2());
        self::assertSame('1000', $adresse->getPostalCode());
        self::assertSame('Bruxelles', $adresse->getCity());
        self::assertSame('BE', $adresse->getCountryCode());
    }

    public function testLeCodePaysEtLeCodePostalSontMisEnMajuscules(): void
    {
        $adresse = new PostalAddress('Ada', '1 rue', null, 'ab12', 'Liège', 'be');

        self::assertSame('BE', $adresse->getCountryCode(), 'Le code pays doit être en majuscules.');
        self::assertSame('AB12', $adresse->getPostalCode(), 'Le code postal doit être en majuscules.');
    }

    public function testUnComplementVideOuBlancDevientNull(): void
    {
        self::assertNull((new PostalAddress('Ada', '1 rue', '', '1000', 'Bruxelles', 'BE'))->getLine2());
        self::assertNull((new PostalAddress('Ada', '1 rue', "  \t ", '1000', 'Bruxelles', 'BE'))->getLine2());
        self::assertNull((new PostalAddress('Ada', '1 rue', null, '1000', 'Bruxelles', 'BE'))->getLine2());
    }

    public function testLaVilleNEstPasModifieeEnCasse(): void
    {
        self::assertSame('Liège', (new PostalAddress('Ada', '1 rue', null, '4000', 'Liège', 'BE'))->getCity());
    }
}
