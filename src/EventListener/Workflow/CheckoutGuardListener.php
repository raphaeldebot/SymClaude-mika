<?php

declare(strict_types=1);

namespace App\EventListener\Workflow;

use App\Entity\Order;
use Symfony\Component\Workflow\Attribute\AsGuardListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/** Une commande vide ne peut pas passer en attente de paiement (protège aussi le back-office et les fixtures). */
#[AsGuardListener(workflow: 'order_process', transition: 'checkout')]
final class CheckoutGuardListener
{
    public function __invoke(GuardEvent $evenement): void
    {
        $commande = $evenement->getSubject();
        if ($commande instanceof Order && $commande->getItems()->isEmpty()) {
            $evenement->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', 'commande_vide'));
        }
    }
}
