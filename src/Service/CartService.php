<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\LigneDePanier;
use App\Entity\Product;
use App\Enum\ResultatAjoutPanier;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Panier de session : ne stocke que des paires [uuid RFC 4122 => quantité].
 * Produits, prix et totaux sont toujours relus en base.
 */
class CartService implements ResetInterface
{
    public const QUANTITE_MAX_PAR_LIGNE = 10;
    private const CLE_SESSION = 'panier';
    private const CLE_SESSION_AVERTISSEMENTS = 'panier_avertissements';

    /**
     * Lignes calculées pour la requête en cours (invalidées à chaque écriture du panier).
     *
     * @var list<LigneDePanier>|null
     */
    private ?array $lignesMemoisees = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $produits,
    ) {
    }

    /** Vide l'état propre à la requête (lignes mémoïsées) ; appelé par le noyau entre deux requêtes (workers, tests). */
    public function reset(): void
    {
        $this->lignesMemoisees = null;
    }

    /**
     * @param Product|null $produitCharge produit déjà chargé par l'appelant (évite une seconde requête) ;
     *                                    ignoré s'il est inactif ou ne correspond pas à l'identifiant
     */
    public function ajouter(Uuid|string $id, int $quantite = 1, ?Product $produitCharge = null): ResultatAjoutPanier
    {
        $cle = $this->normaliser($id);
        if (null === $cle || $quantite < 1) {
            return ResultatAjoutPanier::Indisponible;
        }

        $produit = null !== $produitCharge && $produitCharge->isActive() && $produitCharge->getId()->toRfc4122() === $cle
            ? $produitCharge
            : $this->produits->trouverActifParId($cle);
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
        $this->lignesMemoisees = null;
        $this->requestStack->getSession()->remove(self::CLE_SESSION);
        $this->requestStack->getSession()->remove(self::CLE_SESSION_AVERTISSEMENTS);
    }

    /**
     * Lignes du panier, purgées et ajustées au stock actuel (voir avertissements()).
     *
     * @return list<LigneDePanier>
     */
    public function lignes(): array
    {
        if (null !== $this->lignesMemoisees) {
            return $this->lignesMemoisees;
        }

        $avertissements = [];
        $contenu = $this->lireSession();
        if ([] === $contenu) {
            return $this->lignesMemoisees = [];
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
                $avertissements[] = 'Un article n\'est plus disponible et a été retiré de votre panier.';
                continue;
            }

            $maximum = $this->maximumPour($produit);
            if ($maximum < 1) {
                $avertissements[] = \sprintf('« %s » est en rupture de stock et a été retiré de votre panier.', $produit->getName());
                continue;
            }
            if ($quantite > $maximum) {
                $avertissements[] = \sprintf('La quantité de « %s » a été ramenée à %d (stock disponible).', $produit->getName(), $maximum);
                $quantite = $maximum;
            }

            $nouveau[$cle] = $quantite;
            $lignes[] = new LigneDePanier($produit, $quantite, $produit->getPriceInCents() * $quantite);
        }

        if ($nouveau !== $contenu) {
            $this->ecrireSession($nouveau);
        }
        $this->memoriserAvertissements($avertissements);

        return $this->lignesMemoisees = $lignes;
    }

    /**
     * Avertissements en attente d'affichage, sans les consommer. Ils sont conservés en session :
     * le compteur de l'en-tête, rendu avant le panier, purge le panier le premier et ne doit pas les faire disparaître.
     *
     * @return list<string>
     */
    public function avertissements(): array
    {
        $this->lignes();

        return $this->lireAvertissements();
    }

    /**
     * Retourne les avertissements en attente puis les efface : à appeler par la vue qui les affiche.
     *
     * @return list<string>
     */
    public function consommerAvertissements(): array
    {
        $this->lignes();
        $avertissements = $this->lireAvertissements();
        if ([] !== $avertissements) {
            $this->requestStack->getSession()->remove(self::CLE_SESSION_AVERTISSEMENTS);
        }

        return $avertissements;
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

    /** @return list<string> */
    private function lireAvertissements(): array
    {
        $brut = $this->requestStack->getSession()->get(self::CLE_SESSION_AVERTISSEMENTS, []);

        return \is_array($brut) ? array_values(array_filter($brut, \is_string(...))) : [];
    }

    /** @param list<string> $nouveaux */
    private function memoriserAvertissements(array $nouveaux): void
    {
        if ([] === $nouveaux) {
            return;
        }
        $this->requestStack->getSession()->set(
            self::CLE_SESSION_AVERTISSEMENTS,
            array_values(array_unique([...$this->lireAvertissements(), ...$nouveaux])),
        );
    }

    /** @param array<string, int> $contenu */
    private function ecrireSession(array $contenu): void
    {
        $this->lignesMemoisees = null;
        $session = $this->requestStack->getSession();
        if ([] === $contenu) {
            $session->remove(self::CLE_SESSION);
        } else {
            $session->set(self::CLE_SESSION, $contenu);
        }
    }
}
