<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/** Nombre de produits actifs d'une catégorie. */
final readonly class EffectifCategorie
{
    public function __construct(
        public string $categorie,
        public int $produits,
    ) {
    }
}
