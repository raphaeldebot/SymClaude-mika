<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\OrderStatus;

/** Nombre et montant (centimes) des commandes d'un statut. */
final readonly class StatutSynthese
{
    public function __construct(
        public OrderStatus $statut,
        public int $nombre,
        public int $montantEnCentimes,
    ) {
    }
}
