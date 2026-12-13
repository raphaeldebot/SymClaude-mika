<?php

declare(strict_types=1);

namespace App\Exception;

/** Limite de débit des inscriptions dépassée pour une adresse IP. */
final class TropDInscriptionsException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $delaiEnSecondes = 0)
    {
        parent::__construct($message);
    }
}
