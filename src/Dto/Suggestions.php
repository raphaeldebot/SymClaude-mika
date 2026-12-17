<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Category;
use App\Entity\Product;

/** Suggestions de la recherche de l'en-tête : produits actifs et collections (catégories) correspondants. */
final readonly class Suggestions
{
    /**
     * @param list<Product>  $produits
     * @param list<Category> $collections
     */
    public function __construct(
        public array $produits = [],
        public array $collections = [],
    ) {
    }

    public function nombre(): int
    {
        return \count($this->produits) + \count($this->collections);
    }

    public function estVide(): bool
    {
        return 0 === $this->nombre();
    }
}
