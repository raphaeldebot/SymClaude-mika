<?php

declare(strict_types=1);

namespace App\Enum;

/** Critères de tri du catalogue. La valeur est celle du paramètre d'URL « tri ». */
enum TriCatalogue: string
{
    case Nouveautes = 'nouveautes';
    case PrixCroissant = 'prix-croissant';
    case PrixDecroissant = 'prix-decroissant';
    case Nom = 'nom';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouveautes => 'Nouveautés',
            self::PrixCroissant => 'Prix croissant',
            self::PrixDecroissant => 'Prix décroissant',
            self::Nom => 'Nom (A → Z)',
        };
    }
}
