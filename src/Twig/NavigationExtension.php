<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonction Twig `collections_navigation()` : collections (catégories ayant des produits actifs) pour l'en-tête
 * et le pied de page. Évaluée à l'appel : les pages d'erreur autonomes (sans base.html.twig) n'interrogent pas la base.
 */
final class NavigationExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('collections_navigation', [NavigationRuntime::class, 'collections'])];
    }
}
