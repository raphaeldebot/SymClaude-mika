<?php

declare(strict_types=1);

namespace App\Form\Admin\Model;

use Symfony\Component\Validator\Constraints as Assert;

/** Données du formulaire d'ajustement du stock (delta signé, jamais nul). */
final class AjustementStock
{
    #[Assert\NotNull(message: 'Indiquez une quantité.')]
    #[Assert\NotEqualTo(value: 0, message: 'La quantité ne peut pas être nulle.')]
    #[Assert\Range(min: -10000, max: 10000, notInRangeMessage: 'La quantité doit être comprise entre {{ min }} et {{ max }}.')]
    public ?int $delta = null;

    #[Assert\Length(max: 255, maxMessage: 'Le motif ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $motif = null;
}
