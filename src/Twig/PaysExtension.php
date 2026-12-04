<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Intl\Countries;
use Twig\Attribute\AsTwigFilter;

/** Libellé d'un pays à partir de son code ISO 3166-1 alpha-2 (libellés fournis par Intl, jamais stockés). */
final class PaysExtension
{
    #[AsTwigFilter('nom_pays')]
    public function nomPays(string $code, string $locale = 'fr'): string
    {
        return Countries::exists($code) ? Countries::getName($code, $locale) : $code;
    }
}
