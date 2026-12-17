<?php

declare(strict_types=1);

namespace App\Service\Catalogue;

use App\Dto\CritereCatalogue;
use App\Dto\PageCatalogue;
use App\Dto\Suggestions;
use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\FenetrePagination;

/**
 * Porte d'entrée unique de lecture du catalogue public (contrôleurs et composants Live) :
 * produits actifs seulement, requêtes bornées, une seule requête de liste (catégorie chargée par jointure).
 */
final readonly class LectureCatalogue
{
    /** Longueur minimale (après trim) d'une saisie pour proposer des suggestions. */
    public const SUGGESTIONS_LONGUEUR_MIN = 2;
    /** Longueur maximale prise en compte (alignée sur la recherche du catalogue). */
    public const SUGGESTIONS_LONGUEUR_MAX = 80;
    public const SUGGESTIONS_PRODUITS_MAX = 6;
    public const SUGGESTIONS_COLLECTIONS_MAX = 3;

    public function __construct(
        private ProductRepository $produits,
        private CategoryRepository $categories,
    ) {
    }

    public function paginer(CritereCatalogue $critere, int $parPage): PageCatalogue
    {
        $parPage = max(1, $parPage);
        $page = $this->produits->paginerActifs($critere, $parPage);
        $nbPages = max(1, (int) ceil(\count($page) / $parPage));

        return new PageCatalogue($page, $critere->page, $nbPages, FenetrePagination::calculer($critere->page, $nbPages));
    }

    /**
     * Prix minimum et maximum (centimes) des produits actifs, de la collection si elle est donnée ;
     * null s'il n'y en a aucun.
     *
     * @return array{min: int, max: int}|null
     */
    public function bornesPrix(?Category $categorie = null): ?array
    {
        return $this->produits->bornesPrix($categorie);
    }

    /** Saisie nettoyée (espaces de bord retirés, tronquée) ; chaîne vide si elle est trop courte pour chercher. */
    public static function normaliserSaisie(string $q): string
    {
        $q = mb_substr(trim($q), 0, self::SUGGESTIONS_LONGUEUR_MAX);

        return mb_strlen($q) >= self::SUGGESTIONS_LONGUEUR_MIN ? $q : '';
    }

    /**
     * Suggestions de la recherche de l'en-tête : exactement deux requêtes SQL (produits avec leur catégorie, puis collections),
     * aucune en dessous de deux caractères.
     */
    public function suggestions(string $q): Suggestions
    {
        $q = self::normaliserSaisie($q);
        if ('' === $q) {
            return new Suggestions();
        }

        return new Suggestions(
            $this->produits->suggererParNom($q, self::SUGGESTIONS_PRODUITS_MAX),
            $this->categories->rechercherCollections($q, self::SUGGESTIONS_COLLECTIONS_MAX),
        );
    }
}
