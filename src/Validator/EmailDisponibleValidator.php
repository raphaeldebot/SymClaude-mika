<?php

declare(strict_types=1);

namespace App\Validator;

use App\Repository\UserRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class EmailDisponibleValidator extends ConstraintValidator
{
    public function __construct(private readonly UserRepository $utilisateurs)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof EmailDisponible) {
            throw new UnexpectedTypeException($constraint, EmailDisponible::class);
        }
        if (!\is_string($value) || '' === trim($value)) {
            return;
        }
        if (null !== $this->utilisateurs->findOneBy(['email' => mb_strtolower(trim($value))])) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
