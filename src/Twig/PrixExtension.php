<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (entier) en euros, sans jamais passer par un flottant.
 */
final class PrixExtension
{
    #[AsTwigFilter('prix')]
    public function formaterPrix(int $centimes): string
    {
        $signe = $centimes < 0 ? '-' : '';
        $absolu = abs($centimes);
        $euros = number_format(intdiv($absolu, 100), 0, '', "\u{202F}");

        return \sprintf("%s%s,%02d\u{00A0}€", $signe, $euros, $absolu % 100);
    }
}
