<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** Compteur d'articles de l'en-tête ; se rafraîchit à chaque événement `panier:modifie`. */
#[AsLiveComponent('CartCounter')]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $panier)
    {
    }

    public function getNombreArticles(): int
    {
        return $this->panier->nombreArticles();
    }

    /** Aucune logique : la réception de l'événement déclenche le nouveau rendu. */
    #[LiveListener('panier:modifie')]
    public function rafraichir(): void
    {
    }
}
