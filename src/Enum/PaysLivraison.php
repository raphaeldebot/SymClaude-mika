<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Intl\Countries;

/**
 * Pays vers lesquels la boutique livre (valeur = code ISO 3166-1 alpha-2).
 * Ajouter un pays = ajouter un cas et sa règle de code postal, sans migration.
 */
enum PaysLivraison: string
{
    case Belgique = 'BE';

    /** Pays présélectionné dans le formulaire de commande. */
    public static function parDefaut(): self
    {
        return self::Belgique;
    }

    /** @return list<string> codes ISO admis */
    public static function valeurs(): array
    {
        return array_map(static fn (self $pays): string => $pays->value, self::cases());
    }

    /** Libellé fourni par Intl (aucun libellé en base de données). */
    public function libelle(string $locale = 'fr'): string
    {
        return Countries::getName($this->value, $locale);
    }

    /** Expression régulière PCRE du code postal (utilisée côté serveur). */
    public function motifCodePostal(): string
    {
        return match ($this) {
            self::Belgique => '/^\d{4}$/',
        };
    }

    /** Motif HTML5 `pattern` équivalent (sans délimiteurs ni ancres). */
    public function motifHtml(): string
    {
        return match ($this) {
            self::Belgique => '\d{4}',
        };
    }

    /** Aide à la saisie affichée près du champ. */
    public function exempleCodePostal(): string
    {
        return match ($this) {
            self::Belgique => '1000',
        };
    }
}
