<?php

declare(strict_types=1);

namespace App\Exception;

/** Le panier est vide : il n'y a rien à commander. */
final class PanierVideException extends \RuntimeException
{
    public function __construct(string $message = 'Votre panier est vide.')
    {
        parent::__construct($message);
    }
}
