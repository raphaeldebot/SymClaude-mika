<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaiementImpossibleException;
use App\Exception\StockInsuffisantException;
use App\Payment\PaymentGatewayInterface;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Cycle de paiement d'une commande (ADR 0004). Seul point d'entrée de la confirmation, quelle que soit la passerelle
 * (bouton de la banque factice, webhook Stripe) ; le statut ne change que par le workflow « order_process ».
 */
class PaiementService
{
    public function __construct(
        private readonly PaymentGatewayInterface $passerelle,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'state_machine.order_process')]
        private readonly WorkflowInterface $workflow,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Démarre le paiement et renvoie l'URL de redirection fournie par la passerelle. */
    public function demarrer(Order $commande): string
    {
        return $this->passerelle->demarrerPaiement($commande);
    }

    /**
     * Confirme le paiement : verrou de la ligne, idempotence par référence, enregistrement du paiement puis
     * transition « pay » (stock et email sont traités par CommandePayeeSubscriber, dans la même transaction).
     *
     * @throws PaiementImpossibleException si la commande n'est plus payable, si la garde bloque ou si le stock est insuffisant
     */
    public function confirmer(Order $commande, string $reference): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($commande, $reference): void {
                // Relit la ligne avec « SELECT … FOR UPDATE » : sérialise double clic, rejeu de webhook et conflit pay/cancel.
                $this->entityManager->refresh($commande, LockMode::PESSIMISTIC_WRITE);

                if (OrderStatus::Paid === $commande->getStatus() && $commande->getPaymentReference() === $reference) {
                    return; // Rejeu idempotent
                }
                if (OrderStatus::PendingPayment !== $commande->getStatus()) {
                    throw new PaiementImpossibleException('Cette commande ne peut plus être payée.');
                }

                $blocages = $this->workflow->buildTransitionBlockerList($commande, 'pay');
                if (!$blocages->isEmpty()) {
                    throw new PaiementImpossibleException(iterator_to_array($blocages)[0]->getMessage());
                }

                $commande->recordPayment($reference);
                $this->workflow->apply($commande, 'pay');
            });
        } catch (StockInsuffisantException $exception) {
            // Après le rollback : rien n'est validé (statut, stock, email).
            throw new PaiementImpossibleException('Le stock d\'un article est devenu insuffisant : le paiement n\'a pas été enregistré.', 0, $exception);
        } catch (RetryableException $exception) {
            // Interblocage ou délai de verrou dépassé : transaction annulée, rien n'est validé.
            throw new PaiementImpossibleException('Le paiement n\'a pas pu être traité (opération simultanée) : réessayez dans un instant.', 0, $exception);
        }
    }

    /** « Échec / fonds insuffisants » : aucune transition, la commande reste en attente de paiement. */
    public function signalerEchec(Order $commande): void
    {
        $this->logger->info('Paiement refusé (simulation).', ['commande' => $commande->getId()->toRfc4122()]);
    }

    /** « Abandon » : transition « cancel » sous verrou ; sans effet si la commande est déjà annulée. */
    public function abandonner(Order $commande): void
    {
        $this->entityManager->wrapInTransaction(function () use ($commande): void {
            $this->entityManager->refresh($commande, LockMode::PESSIMISTIC_WRITE);

            if (OrderStatus::Cancelled === $commande->getStatus()) {
                return;
            }
            if (!$this->workflow->can($commande, 'cancel')) {
                throw new PaiementImpossibleException('Cette commande ne peut plus être annulée.');
            }
            $this->workflow->apply($commande, 'cancel');
        });
    }
}
