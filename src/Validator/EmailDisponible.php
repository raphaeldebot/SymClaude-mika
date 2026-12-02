<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** Vérifie qu'aucun compte n'existe déjà avec cet email. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class EmailDisponible extends Constraint
{
    public string $message = 'Un compte existe déjà avec cet email.';
}
