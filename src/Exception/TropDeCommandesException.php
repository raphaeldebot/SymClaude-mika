<?php

declare(strict_types=1);

namespace App\Exception;

/** Limite de débit des créations de commande dépassée pour un utilisateur. */
final class TropDeCommandesException extends \RuntimeException
{
}
