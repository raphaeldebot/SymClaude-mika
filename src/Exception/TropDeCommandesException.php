<?php

declare(strict_types=1);

namespace App\Exception;

/** Limite de débit des créations de commande atteinte (compte ou IP) ; le message est destiné au client. */
final class TropDeCommandesException extends \RuntimeException
{
}
