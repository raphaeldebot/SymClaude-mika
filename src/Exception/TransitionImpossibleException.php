<?php

declare(strict_types=1);

namespace App\Exception;

/** La transition demandée par l'administration n'est pas possible depuis l'état courant de la commande. Message affichable. */
final class TransitionImpossibleException extends \RuntimeException
{
}
