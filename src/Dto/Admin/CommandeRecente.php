<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\OrderStatus;

/** Ligne de la liste « dernières commandes » du tableau de bord. */
final readonly class CommandeRecente
{
    public function __construct(
        public string $id,
        public string $client,
        public \DateTimeImmutable $creeeLe,
        public int $totalEnCentimes,
        public OrderStatus $statut,
    ) {
    }

    /** Référence courte : la fin de l'UUIDv7 (la partie aléatoire), pas le préfixe horodaté. */
    public function reference(): string
    {
        return strtoupper(substr($this->id, -8));
    }
}
