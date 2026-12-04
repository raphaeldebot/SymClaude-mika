<?php

declare(strict_types=1);

namespace App\Dto;

/** Panier tel qu'il sera commandé : lignes relues en base, total et empreinte de contrôle. */
final readonly class RecapitulatifPanier
{
    /**
     * @param list<LigneDePanier> $lignes
     * @param list<string>        $avertissements
     */
    public function __construct(
        public array $lignes,
        public int $totalEnCentimes,
        public int $nombreArticles,
        public string $empreinte,
        public array $avertissements = [],
    ) {
    }
}
