<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;
use App\Service\CartService;

/** Ligne de panier calculée à la lecture : jamais persistée, recalculée depuis les prix actuels. */
final readonly class LigneDePanier
{
    public function __construct(
        public Product $produit,
        public int $quantite,
        public int $totalEnCentimes,
    ) {
    }

    /** Quantité maximale que l'on peut encore commander pour ce produit (stock et plafond global). */
    public function quantiteMax(): int
    {
        return min($this->produit->getStock(), CartService::QUANTITE_MAX_PAR_LIGNE);
    }
}
