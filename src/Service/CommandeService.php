<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\LigneDePanier;
use App\Dto\RecapitulatifPanier;
use App\Dto\ValidationCommande;
use App\Entity\Order;
use App\Entity\PostalAddress;
use App\Entity\User;
use App\Exception\PanierModifieException;
use App\Exception\PanierVideException;
use App\Exception\TropDeCommandesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier de session en commande « en attente de paiement ».
 * Le statut n'est jamais affecté directement : il passe par la transition « checkout » du workflow.
 */
class CommandeService
{
    public function __construct(
        private readonly CartService $panier,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'state_machine.order_process')]
        private readonly WorkflowInterface $workflow,
        private readonly RateLimiterFactoryInterface $commandeLimiter,
    ) {
    }

    /**
     * Récapitulatif du panier (relu en base) avec son empreinte.
     *
     * @throws PanierVideException si le panier est vide
     */
    public function preparer(): RecapitulatifPanier
    {
        $lignes = $this->panier->lignes();
        $avertissements = $this->panier->consommerAvertissements();
        if ([] === $lignes) {
            throw new PanierVideException();
        }

        return new RecapitulatifPanier(
            $lignes,
            array_sum(array_map(static fn (LigneDePanier $l): int => $l->totalEnCentimes, $lignes)),
            array_sum(array_map(static fn (LigneDePanier $l): int => $l->quantite, $lignes)),
            $this->calculerEmpreinte($lignes),
            $avertissements,
        );
    }

    /**
     * Crée la commande de façon atomique (snapshot des lignes et de l'adresse, transition « checkout »),
     * puis vide le panier une fois la transaction validée.
     *
     * @throws PanierVideException     si le panier est vide
     * @throws PanierModifieException  si le panier a changé depuis l'affichage du récapitulatif
     * @throws TropDeCommandesException si l'utilisateur a dépassé sa limite horaire de commandes
     */
    public function passer(User $client, ValidationCommande $donnees): Order
    {
        if (!$this->commandeLimiter->create($client->getId()->toRfc4122())->consume()->isAccepted()) {
            throw new TropDeCommandesException('Trop de commandes passées en peu de temps.');
        }

        // Contrôles métier avant la transaction : wrapInTransaction() ferme l'EntityManager en cas d'échec.
        $recapitulatif = $this->preparer();
        if ([] !== $recapitulatif->avertissements) {
            throw new PanierModifieException($recapitulatif);
        }
        if (!hash_equals($recapitulatif->empreinte, $donnees->empreintePanier)) {
            throw new PanierModifieException(new RecapitulatifPanier(
                $recapitulatif->lignes,
                $recapitulatif->totalEnCentimes,
                $recapitulatif->nombreArticles,
                $recapitulatif->empreinte,
                ['Votre panier a été modifié depuis l\'affichage du récapitulatif : vérifiez-le avant de confirmer.'],
            ));
        }

        $adresse = new PostalAddress(
            $donnees->nomDestinataire,
            $donnees->ligne1,
            $donnees->ligne2,
            $donnees->codePostal,
            $donnees->ville,
            $donnees->pays,
        );

        $commande = $this->entityManager->wrapInTransaction(function () use ($client, $adresse, $recapitulatif): Order {
            $commande = new Order($client, $adresse);
            foreach ($recapitulatif->lignes as $ligne) {
                $commande->addItem($ligne->produit, $ligne->quantite);
            }
            // La commande est insérée directement en « pending_payment » : transition avant le flush.
            $this->workflow->apply($commande, 'checkout');
            $this->entityManager->persist($commande);

            return $commande;
        });

        $this->panier->vider();

        return $commande;
    }

    /**
     * SHA-256 de la liste triée « uuid:quantité:prix unitaire en centimes ».
     *
     * @param list<LigneDePanier> $lignes
     */
    private function calculerEmpreinte(array $lignes): string
    {
        $elements = array_map(
            static fn (LigneDePanier $l): string => \sprintf('%s:%d:%d', $l->produit->getId()->toRfc4122(), $l->quantite, $l->produit->getPriceInCents()),
            $lignes,
        );
        sort($elements);

        return hash('sha256', implode('|', $elements));
    }
}
