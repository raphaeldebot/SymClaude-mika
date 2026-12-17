<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Category;
use App\Enum\TriCatalogue;

/**
 * Critères de lecture du catalogue, indépendants de leur origine (URL ou composant Live).
 * Les prix sont des centimes entiers (jamais de float). Un critère incohérent est refusé à la construction.
 */
final readonly class CritereCatalogue
{
    public ?string $q;

    public function __construct(
        public ?Category $categorie = null,
        ?string $q = null,
        public TriCatalogue $tri = TriCatalogue::Nouveautes,
        public bool $enStock = false,
        public ?int $prixMinEnCentimes = null,
        public ?int $prixMaxEnCentimes = null,
        public int $page = 1,
    ) {
        if ($page < 1) {
            throw new \InvalidArgumentException('La page doit être un entier positif.');
        }
        foreach (['prixMinEnCentimes' => $prixMinEnCentimes, 'prixMaxEnCentimes' => $prixMaxEnCentimes] as $nom => $valeur) {
            if (null !== $valeur && ($valeur < 0 || $valeur > CatalogueQuery::PRIX_MAX_EN_CENTIMES)) {
                throw new \InvalidArgumentException(\sprintf('Le paramètre %s est hors bornes.', $nom));
            }
        }
        if (null !== $prixMinEnCentimes && null !== $prixMaxEnCentimes && $prixMinEnCentimes > $prixMaxEnCentimes) {
            throw new \InvalidArgumentException('Le prix minimum ne peut pas dépasser le prix maximum.');
        }

        $nettoye = null === $q ? '' : trim($q);
        $this->q = '' === $nettoye ? null : $nettoye;
    }

    /** Construit le critère depuis la requête HTTP déjà validée (chemin rendu serveur, sans JavaScript). */
    public static function depuisRequete(CatalogueQuery $requete, ?Category $categorie = null): self
    {
        return new self(
            $categorie,
            $requete->q,
            $requete->tri,
            $requete->enStock,
            $requete->prixMinEnCentimes(),
            $requete->prixMaxEnCentimes(),
            $requete->page,
        );
    }

    public function aUnFiltrePrix(): bool
    {
        return null !== $this->prixMinEnCentimes || null !== $this->prixMaxEnCentimes;
    }
}
