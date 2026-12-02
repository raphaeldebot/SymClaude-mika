<?php

declare(strict_types=1);

namespace App\Enum;

/** Issue d'une tentative d'ajout au panier. */
enum ResultatAjoutPanier: string
{
    case Ajoute = 'ajoute';
    /** Ajouté, mais la quantité a été ramenée au maximum autorisé. */
    case Plafonne = 'plafonne';
    /** Rien n'a pu être ajouté : la ligne est déjà au maximum. */
    case DejaAuMaximum = 'deja_au_maximum';
    case Rupture = 'rupture';
    /** Produit inconnu, inactif ou identifiant invalide. */
    case Indisponible = 'indisponible';

    public function estSucces(): bool
    {
        return self::Ajoute === $this || self::Plafonne === $this;
    }
}
