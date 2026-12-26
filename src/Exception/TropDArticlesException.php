<?php

declare(strict_types=1);

namespace App\Exception;

use App\Dto\RecapitulatifPanier;

/** La commande dépasse le nombre maximal d'unités : le panier est conservé tel quel. */
final class TropDArticlesException extends \RuntimeException
{
    public function __construct(public readonly RecapitulatifPanier $recapitulatif)
    {
        parent::__construct('Trop d\'articles dans la commande.');
    }
}
