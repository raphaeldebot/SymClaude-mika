<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Enum\ResultatAjoutPanier;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » (fiche produit avec quantité, ou version compacte sur les cartes).
 * Le panier de l'en-tête est rafraîchi par l'événement Live `panier:modifie`.
 */
#[AsLiveComponent('AddToCartButton')]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public string $produitId = '';

    #[LiveProp]
    public bool $compact = false;

    #[LiveProp(writable: true)]
    public int $quantite = 1;

    /** Numéro de l'action : change la clé du message pour rejouer son animation à chaque clic. */
    #[LiveProp]
    public int $rang = 0;

    public ?string $message = null;
    public bool $succes = false;

    private ?Product $produit = null;
    private bool $produitCharge = false;

    public function __construct(
        private readonly ProductRepository $produits,
        private readonly CartService $panier,
    ) {
    }

    /**
     * Reçoit le produit déjà chargé par la carte ou la fiche (rendu initial seulement) : aucune requête de plus.
     * Lors d'un rendu Live, seul produitId est rehydraté et le produit est relu une seule fois.
     */
    public function mount(?Product $produit = null): void
    {
        if (null !== $produit) {
            $this->produit = $produit;
            $this->produitCharge = true;
            $this->produitId = $produit->getId()->toRfc4122();
        }
    }

    public function getProduit(): ?Product
    {
        if (!$this->produitCharge) {
            $this->produit = $this->produits->trouverActifParId($this->produitId);
            $this->produitCharge = true;
        }

        return $this->produit;
    }

    public function getQuantiteMax(): int
    {
        $produit = $this->getProduit();

        return null === $produit ? 0 : min($produit->getStock(), CartService::QUANTITE_MAX_PAR_LIGNE);
    }

    #[LiveAction]
    public function ajouter(): void
    {
        $maximum = max(1, $this->getQuantiteMax());
        $this->quantite = max(1, min($this->quantite, $maximum));
        ++$this->rang;

        $resultat = $this->panier->ajouter($this->produitId, $this->quantite, $this->getProduit());
        $this->succes = $resultat->estSucces();
        $this->message = match ($resultat) {
            ResultatAjoutPanier::Ajoute => 'Ajouté au panier.',
            ResultatAjoutPanier::Plafonne => 'Ajouté au panier (quantité limitée au maximum autorisé).',
            ResultatAjoutPanier::DejaAuMaximum => 'Vous avez déjà la quantité maximale dans votre panier.',
            ResultatAjoutPanier::Rupture => 'Ce produit est en rupture de stock.',
            ResultatAjoutPanier::Indisponible => 'Ce produit n\'est plus disponible.',
        };

        if ($this->succes) {
            $this->emit('panier:modifie');
        }
    }
}
