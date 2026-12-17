<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Barre d'un graphique SVG : coordonnées entières précalculées (aucun attribut style, aucun flottant).
 * Le repère va de 0 (haut) à GraphiqueBarres::HAUTEUR (bas) ; y est donc HAUTEUR - hauteur.
 */
final readonly class Barre
{
    public function __construct(
        public string $libelle,
        public int $valeur,
        public int $x,
        public int $y,
        public int $largeur,
        public int $hauteur,
        public bool $etiquetteVisible,
        public string $classe = '',
    ) {
    }

    /** Abscisse du centre, pour l'étiquette (centrée par text-anchor). */
    public function centre(): int
    {
        return $this->x + intdiv($this->largeur, 2);
    }
}
