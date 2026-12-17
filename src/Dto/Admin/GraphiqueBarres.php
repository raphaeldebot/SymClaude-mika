<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Graphique à barres rendu côté serveur en SVG : toutes les dimensions sont des entiers calculés ici.
 */
final readonly class GraphiqueBarres
{
    public const LARGEUR = 600;
    public const HAUTEUR = 120;
    /** Hauteur totale du SVG : le graphique plus la bande des étiquettes. */
    public const HAUTEUR_TOTALE = 146;
    private const PAS_MAX = 80;

    /** @param list<Barre> $barres */
    private function __construct(
        public array $barres,
        public int $maximum,
    ) {
    }

    /**
     * @param list<array{libelle: string, valeur: int, classe?: string}> $points
     * @param int                                                       $pasEtiquette une étiquette SVG tous les N points (0 = aucune)
     */
    public static function depuis(array $points, int $pasEtiquette = 0): self
    {
        $nombre = \count($points);
        if (0 === $nombre) {
            return new self([], 0);
        }

        $maximum = max(array_map(static fn (array $p): int => $p['valeur'], $points));
        $pas = min(self::PAS_MAX, intdiv(self::LARGEUR, $nombre));
        $largeur = max(2, intdiv($pas * 7, 10));
        // Centre le graphique si le pas est plafonné.
        $decalage = intdiv(self::LARGEUR - $pas * $nombre, 2);

        $barres = [];
        foreach ($points as $i => $point) {
            // Une barre non nulle a au moins 2 unités de haut pour rester visible.
            $hauteur = $maximum > 0 && $point['valeur'] > 0
                ? max(2, intdiv($point['valeur'] * self::HAUTEUR, $maximum))
                : 0;
            $barres[] = new Barre(
                $point['libelle'],
                $point['valeur'],
                $decalage + $i * $pas + intdiv($pas - $largeur, 2),
                self::HAUTEUR - $hauteur,
                $largeur,
                $hauteur,
                $pasEtiquette > 0 && 0 === $i % $pasEtiquette,
                $point['classe'] ?? '',
            );
        }

        return new self($barres, $maximum);
    }

    /** Attribut viewBox du SVG (entiers). */
    public function viewBox(): string
    {
        return '0 0 '.self::LARGEUR.' '.self::HAUTEUR_TOTALE;
    }

    public function largeurTotale(): int
    {
        return self::LARGEUR;
    }

    /** Ordonnée de l'axe horizontal (bas des barres). */
    public function hauteurAxe(): int
    {
        return self::HAUTEUR;
    }

    public function estVide(): bool
    {
        return 0 === $this->maximum;
    }
}
