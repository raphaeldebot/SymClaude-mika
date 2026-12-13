<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\CleLimiteur;
use PHPUnit\Framework\TestCase;

final class CleLimiteurTest extends TestCase
{
    public function testIpv4RestePrecise(): void
    {
        self::assertSame('203.0.113.7', CleLimiteur::depuisIp('203.0.113.7'));
        self::assertNotSame(CleLimiteur::depuisIp('203.0.113.7'), CleLimiteur::depuisIp('203.0.113.8'));
    }

    public function testIpv6DuMemePrefixe64DonneLaMemeCle(): void
    {
        $a = CleLimiteur::depuisIp('2001:db8:1:2:aaaa:bbbb:cccc:dddd');
        $b = CleLimiteur::depuisIp('2001:db8:1:2::1');

        self::assertSame($a, $b);
        self::assertSame('2001:db8:1:2::/64', $a);
    }

    public function testIpv6DePrefixes64DifferentsDonneDesClesDifferentes(): void
    {
        self::assertNotSame(
            CleLimiteur::depuisIp('2001:db8:1:2::1'),
            CleLimiteur::depuisIp('2001:db8:1:3::1'),
        );
    }

    public function testIpv6MappeeSurIpv4EstTraiteeCommeIpv4(): void
    {
        self::assertSame('203.0.113.7', CleLimiteur::depuisIp('::ffff:203.0.113.7'));
    }

    public function testIpInvalideOuAbsenteDonneLaCleInconnue(): void
    {
        self::assertSame('inconnue', CleLimiteur::depuisIp('pas-une-ip'));
        self::assertSame('inconnue', CleLimiteur::depuisIp(''));
        self::assertSame('inconnue', CleLimiteur::depuisIp(null));
    }
}
