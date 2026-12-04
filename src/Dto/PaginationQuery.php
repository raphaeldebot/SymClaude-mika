<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Paramètre de pagination des listes (?page=N). */
final readonly class PaginationQuery
{
    public function __construct(
        #[Assert\Positive(message: 'La page doit être un entier positif.')]
        public int $page = 1,
    ) {
    }
}
