<?php

declare(strict_types=1);

namespace App\Exception;

use App\Dto\RecapitulatifPanier;

/** Le panier a changé (stock, prix, article retiré) depuis l'affichage du récapitulatif : rien n'a été commandé. */
final class PanierModifieException extends \RuntimeException
{
    public function __construct(public readonly RecapitulatifPanier $recapitulatif)
    {
        parent::__construct('Votre panier a été modifié depuis l\'affichage du récapitulatif.');
    }

    /** @return list<string> */
    public function getAvertissements(): array
    {
        return $this->recapitulatif->avertissements;
    }
}
