<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Category;

/** Aperçu d'une collection (catégorie ayant au moins un produit actif) pour l'accueil et le catalogue. */
final readonly class ApercuCollection
{
    public function __construct(
        public Category $categorie,
        public int $nombreProduits,
        /** Nom de fichier de l'image du produit actif le plus récent de la collection, ou null. */
        public ?string $image,
        /** @var list<string> Jusqu'à 3 images (produits actifs les plus récents), la première étant `image` ; vide si aucune. */
        public array $images = [],
    ) {
    }
}
