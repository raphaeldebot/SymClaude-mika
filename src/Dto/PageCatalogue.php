<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/** Une page de produits actifs avec sa pagination (numéros de pages avec élision, `null` = points de suspension). */
final readonly class PageCatalogue
{
    /**
     * @param \Countable&\Traversable<int, Product> $produits
     * @param list<int|null>                        $pagesAffichees
     */
    public function __construct(
        public \Countable&\Traversable $produits,
        public int $pageCourante,
        public int $nbPages,
        public array $pagesAffichees,
    ) {
    }

    /** Page vide, sans aucune requête SQL (recherche refusée par le limiteur). */
    public static function vide(): self
    {
        return new self(new \ArrayObject(), 1, 1, [1]);
    }
}
