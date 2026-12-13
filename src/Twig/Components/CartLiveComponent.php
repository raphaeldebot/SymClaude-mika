<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\LigneDePanier;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** Contenu du panier : lignes, quantités modifiables, sous-total. */
#[AsLiveComponent('CartLive')]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** @var list<LigneDePanier>|null */
    private ?array $lignes = null;

    /** @var list<string>|null */
    private ?array $avertissements = null;

    public function __construct(private readonly CartService $panier)
    {
    }

    /** @return list<LigneDePanier> */
    public function getLignes(): array
    {
        return $this->lignes ??= $this->panier->lignes();
    }

    /** @return list<string> */
    public function getAvertissements(): array
    {
        // Consommés une seule fois par rendu : ils ont pu être produits plus tôt dans la requête (compteur de l'en-tête).
        return $this->avertissements ??= $this->panier->consommerAvertissements();
    }

    public function getSousTotalEnCentimes(): int
    {
        return array_sum(array_map(static fn (LigneDePanier $l): int => $l->totalEnCentimes, $this->getLignes()));
    }

    public function getNombreArticles(): int
    {
        return array_sum(array_map(static fn (LigneDePanier $l): int => $l->quantite, $this->getLignes()));
    }

    #[LiveAction]
    public function incrementer(#[LiveArg] string $id): void
    {
        $this->changerQuantite($id, 1);
    }

    #[LiveAction]
    public function decrementer(#[LiveArg] string $id): void
    {
        $this->changerQuantite($id, -1);
    }

    #[LiveAction]
    public function retirer(#[LiveArg] string $id): void
    {
        $this->panier->retirer($id);
        $this->actualiser();
    }

    #[LiveAction]
    public function vider(): void
    {
        $this->panier->vider();
        $this->actualiser();
    }

    #[LiveListener('panier:modifie')]
    public function rafraichir(): void
    {
        $this->lignes = null;
    }

    private function changerQuantite(string $id, int $delta): void
    {
        foreach ($this->getLignes() as $ligne) {
            if ($ligne->produit->getId()->toRfc4122() === strtolower($id)) {
                $this->panier->modifierQuantite($id, $ligne->quantite + $delta);
                break;
            }
        }
        $this->actualiser();
    }

    private function actualiser(): void
    {
        $this->lignes = null;
        $this->emit('panier:modifie');
    }
}
