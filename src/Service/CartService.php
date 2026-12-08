<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\LigneDePanier;
use App\Entity\Product;
use App\Enum\ResultatAjoutPanier;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Panier de session : ne stocke que des paires [uuid RFC 4122 => quantité].
 * Produits, prix et totaux sont toujours relus en base.
 */
class CartService
{
    public const QUANTITE_MAX_PAR_LIGNE = 10;
    private const CLE_SESSION = 'panier';

    /** @var list<string> */
    private array $avertissements = [];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $produits,
    ) {
    }

    public function ajouter(Uuid|string $id, int $quantite = 1): ResultatAjoutPanier
    {
        $cle = $this->normaliser($id);
        if (null === $cle || $quantite < 1) {
            return ResultatAjoutPanier::Indisponible;
        }

        $produit = $this->produits->trouverActifParId($cle);
        if (null === $produit) {
            return ResultatAjoutPanier::Indisponible;
        }

        $maximum = $this->maximumPour($produit);
        if ($maximum < 1) {
            return ResultatAjoutPanier::Rupture;
        }

        $contenu = $this->lireSession();
        $actuelle = $contenu[$cle] ?? 0;
        if ($actuelle >= $maximum) {
            return ResultatAjoutPanier::DejaAuMaximum;
        }

        $souhaitee = $actuelle + $quantite;
        $contenu[$cle] = min($souhaitee, $maximum);
        $this->ecrireSession($contenu);

        return $souhaitee > $maximum ? ResultatAjoutPanier::Plafonne : ResultatAjoutPanier::Ajoute;
    }

    /** Fixe la quantité d'une ligne existante (bornée entre 1 et le maximum autorisé). */
    public function modifierQuantite(Uuid|string $id, int $quantite): void
    {
        $cle = $this->normaliser($id);
        $contenu = $this->lireSession();
        if (null === $cle || !isset($contenu[$cle])) {
            return;
        }

        $produit = $this->produits->trouverActifParId($cle);
        if (null === $produit || $this->maximumPour($produit) < 1) {
            unset($contenu[$cle]);
        } else {
            $contenu[$cle] = max(1, min($quantite, $this->maximumPour($produit)));
        }
        $this->ecrireSession($contenu);
    }

    public function retirer(Uuid|string $id): void
    {
        $cle = $this->normaliser($id);
        $contenu = $this->lireSession();
        if (null !== $cle && isset($contenu[$cle])) {
            unset($contenu[$cle]);
            $this->ecrireSession($contenu);
        }
    }

    public function vider(): void
    {
        $this->requestStack->getSession()->remove(self::CLE_SESSION);
    }

    /**
     * Lignes du panier, purgées et ajustées au stock actuel (voir avertissements()).
     *
     * @return list<LigneDePanier>
     */
    public function lignes(): array
    {
        $this->avertissements = [];
        $contenu = $this->lireSession();
        if ([] === $contenu) {
            return [];
        }

        $trouves = [];
        foreach ($this->produits->trouverActifsParIds(array_keys($contenu)) as $produit) {
            $trouves[$produit->getId()->toRfc4122()] = $produit;
        }

        $lignes = [];
        $nouveau = [];
        foreach ($contenu as $cle => $quantite) {
            $produit = $trouves[$cle] ?? null;
            if (null === $produit) {
                $this->avertissements[] = 'Un article n\'est plus disponible et a été retiré de votre panier.';
                continue;
            }

            $maximum = $this->maximumPour($produit);
            if ($maximum < 1) {
                $this->avertissements[] = \sprintf('« %s » est en rupture de stock et a été retiré de votre panier.', $produit->getName());
                continue;
            }
            if ($quantite > $maximum) {
                $this->avertissements[] = \sprintf('La quantité de « %s » a été ramenée à %d (stock disponible).', $produit->getName(), $maximum);
                $quantite = $maximum;
            }

            $nouveau[$cle] = $quantite;
            $lignes[] = new LigneDePanier($produit, $quantite, $produit->getPriceInCents() * $quantite);
        }

        if ($nouveau !== $contenu) {
            $this->ecrireSession($nouveau);
        }

        return $lignes;
    }

    /**
     * Messages informatifs produits par le dernier appel à lignes().
     *
     * @return list<string>
     */
    public function avertissements(): array
    {
        return $this->avertissements;
    }

    public function nombreArticles(): int
    {
        return array_sum(array_map(static fn (LigneDePanier $l): int => $l->quantite, $this->lignes()));
    }

    public function sousTotalEnCentimes(): int
    {
        return array_sum(array_map(static fn (LigneDePanier $l): int => $l->totalEnCentimes, $this->lignes()));
    }

    private function maximumPour(Product $produit): int
    {
        return min($produit->getStock(), self::QUANTITE_MAX_PAR_LIGNE);
    }

    private function normaliser(Uuid|string $id): ?string
    {
        if ($id instanceof Uuid) {
            return $id->toRfc4122();
        }

        return Uuid::isValid($id) ? Uuid::fromString($id)->toRfc4122() : null;
    }

    /**
     * Lit la session en écartant toute entrée mal formée.
     *
     * @return array<string, int>
     */
    private function lireSession(): array
    {
        $brut = $this->requestStack->getSession()->get(self::CLE_SESSION, []);
        $contenu = [];
        if (\is_array($brut)) {
            foreach ($brut as $cle => $quantite) {
                if (\is_string($cle) && Uuid::isValid($cle) && \is_int($quantite) && $quantite >= 1) {
                    $contenu[Uuid::fromString($cle)->toRfc4122()] = $quantite;
                }
            }
        }

        return $contenu;
    }

    /** @param array<string, int> $contenu */
    private function ecrireSession(array $contenu): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $contenu) {
            $session->remove(self::CLE_SESSION);
        } else {
            $session->set(self::CLE_SESSION, $contenu);
        }
    }
}
