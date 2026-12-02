<?php

declare(strict_types=1);

namespace App\Exception;

/** Un compte existe déjà avec cet email (course détectée à l'écriture en base). */
final class EmailDejaUtiliseException extends \RuntimeException
{
}
