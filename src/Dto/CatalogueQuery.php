<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\TriCatalogue;
use Symfony\Component\Validator\Constraints as Assert;

/** Paramètres de la page de catalogue (?page=N&tri=…&enStock=1). Un tri inconnu est rejeté (404), comme une page invalide. */
final readonly class CatalogueQuery
{
    public function __construct(
        #[Assert\Positive(message: 'La page doit être un entier positif.')]
        #[Assert\LessThanOrEqual(value: 10000, message: 'La page ne peut pas dépasser {{ compared_value }}.')]
        public int $page = 1,
        public TriCatalogue $tri = TriCatalogue::Nouveautes,
        public bool $enStock = false,
    ) {
    }
}
