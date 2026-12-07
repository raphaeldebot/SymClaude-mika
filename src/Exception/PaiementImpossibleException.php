<?php

declare(strict_types=1);

namespace App\Exception;

/** Le paiement de la commande ne peut pas être confirmé (statut, garde ou stock). Le message est affichable au client. */
final class PaiementImpossibleException extends \RuntimeException
{
}
