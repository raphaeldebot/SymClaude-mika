<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/** Produit actif en rupture ou à stock faible. */
final readonly class ProduitAReapprovisionner
{
    public function __construct(
        public string $id,
        public string $nom,
        public string $categorie,
        public int $stock,
    ) {
    }
}
