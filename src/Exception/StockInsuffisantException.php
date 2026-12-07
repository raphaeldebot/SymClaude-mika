<?php

declare(strict_types=1);

namespace App\Exception;

/** Le stock d'un produit est insuffisant au moment de la décrémentation (fait échouer toute la transaction de paiement). */
final class StockInsuffisantException extends \RuntimeException
{
}
