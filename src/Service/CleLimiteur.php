<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Clé de limiteur de débit dérivée d'une adresse IP.
 *
 * IPv4 : adresse exacte. IPv6 : préfixe /64 (un abonné reçoit au moins un /64 : sans cela,
 * il contournerait la limite en changeant d'adresse à l'intérieur de son réseau).
 */
final class CleLimiteur
{
    public const INCONNUE = 'inconnue';

    public static function depuisIp(?string $ip): string
    {
        if (null === $ip || '' === $ip) {
            return self::INCONNUE;
        }

        $binaire = @inet_pton($ip);
        if (false === $binaire) {
            return self::INCONNUE;
        }

        if (4 === \strlen($binaire)) {
            return $ip;
        }

        // IPv6 mappée sur IPv4 (::ffff:a.b.c.d) : traitée comme l'IPv4 correspondante.
        if (str_starts_with($binaire, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($binaire, 12));
        }

        return inet_ntop(substr($binaire, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
