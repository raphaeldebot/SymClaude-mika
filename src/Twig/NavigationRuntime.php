<?php

declare(strict_types=1);

namespace App\Twig;

use App\Repository\CategoryRepository;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

/** Une seule requête par requête HTTP, même si la fonction est appelée dans l'en-tête et dans le pied de page. */
final class NavigationRuntime implements RuntimeExtensionInterface, ResetInterface
{
    /** @var list<array{name: string, slug: string}>|null */
    private ?array $collections = null;

    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    /** @return list<array{name: string, slug: string}> */
    public function collections(): array
    {
        return $this->collections ??= $this->categories->listerPourNavigation();
    }

    public function reset(): void
    {
        $this->collections = null;
    }
}
