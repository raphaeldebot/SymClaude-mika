<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/** Ventes simulées d'un jour (jour sans vente : zéros). */
final readonly class VenteJour
{
    public function __construct(
        public \DateTimeImmutable $jour,
        public int $commandes,
        public int $montantEnCentimes,
    ) {
    }
}
