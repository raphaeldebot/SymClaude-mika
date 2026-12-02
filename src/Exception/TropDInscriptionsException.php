<?php

declare(strict_types=1);

namespace App\Exception;

/** Limite de débit des inscriptions dépassée pour une adresse IP. */
final class TropDInscriptionsException extends \RuntimeException
{
}
