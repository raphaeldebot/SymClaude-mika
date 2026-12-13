<?php

declare(strict_types=1);

namespace App\Service;

/** Numéros de pages à afficher, avec élision : 1 … 4 5 6 … 20. */
final class FenetrePagination
{
    /**
     * @return list<int|null> numéros de pages dans l'ordre ; null = points de suspension
     */
    public static function calculer(int $courante, int $total, int $rayon = 1): array
    {
        $total = max(1, $total);
        $courante = min(max(1, $courante), $total);
        $rayon = max(0, $rayon);

        $pages = [];
        for ($page = 1; $page <= $total; ++$page) {
            if (1 === $page || $total === $page || abs($page - $courante) <= $rayon) {
                $pages[] = $page;
            }
        }

        $resultat = [];
        $precedente = 0;
        foreach ($pages as $page) {
            if ($page - $precedente > 2) {
                $resultat[] = null;
            } elseif ($page - $precedente === 2) {
                // Une seule page masquée : autant l'afficher qu'afficher des points de suspension.
                $resultat[] = $page - 1;
            }
            $resultat[] = $page;
            $precedente = $page;
        }

        return $resultat;
    }
}
