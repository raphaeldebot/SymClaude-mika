<?php

declare(strict_types=1);

namespace App\EventListener\Workflow;

use App\Entity\Order;
use Symfony\Component\Workflow\Attribute\AsGuardListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Contrôle de lecture avant paiement : produit encore présent et stock suffisant (message clair, `can()` exact).
 * Il ne protège pas d'une course : l'anti-survente est assuré par l'UPDATE conditionnel du subscriber (ADR 0004).
 */
#[AsGuardListener(workflow: 'order_process', transition: 'pay')]
final class PayGuardListener
{
    public function __invoke(GuardEvent $evenement): void
    {
        $commande = $evenement->getSubject();
        if (!$commande instanceof Order) {
            return;
        }

        foreach ($commande->getItems() as $ligne) {
            $produit = $ligne->getProduct();
            if (null === $produit) {
                $evenement->addTransitionBlocker(new TransitionBlocker(
                    \sprintf('L\'article « %s » n\'est plus disponible.', $ligne->getProductName()),
                    'article_indisponible',
                ));
            } elseif ($produit->getStock() < $ligne->getQuantity()) {
                $evenement->addTransitionBlocker(new TransitionBlocker(
                    \sprintf('Le stock de l\'article « %s » est insuffisant.', $ligne->getProductName()),
                    'stock_insuffisant',
                ));
            }
        }
    }
}
