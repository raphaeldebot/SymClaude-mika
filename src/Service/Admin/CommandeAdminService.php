<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\TransitionImpossibleException;
use App\Service\PaiementService;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Actions d'administration sur une commande (ADR 0005, décisions 15 et 16) : expédition, annulation, remboursement
 * et paiement manuel. Le statut ne change que par le workflow « order_process ».
 */
class CommandeAdminService
{
    /** Transitions autorisées à l'administration : jamais « checkout » ni « pay » (le paiement a son propre chemin). */
    public const TRANSITIONS_AUTORISEES = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'state_machine.order_process')]
        private readonly WorkflowInterface $workflow,
        private readonly PaiementService $paiementService,
        #[Autowire(service: 'monolog.logger.admin')]
        private readonly LoggerInterface $logger,
        private readonly Security $security,
    ) {
    }

    /**
     * @throws \InvalidArgumentException si la transition n'est pas dans la liste blanche
     * @throws TransitionImpossibleException si la transition est impossible depuis l'état courant
     */
    public function appliquer(Order $commande, string $transition): void
    {
        if (!\in_array($transition, self::TRANSITIONS_AUTORISEES, true)) {
            throw new \InvalidArgumentException(sprintf('Transition « %s » non autorisée à l\'administration.', $transition));
        }

        $ancienStatut = null;
        try {
            $this->entityManager->wrapInTransaction(function () use ($commande, $transition, &$ancienStatut): void {
                // Verrou de ligne : sérialise avec un paiement ou une autre action d'administration simultanés.
                $this->entityManager->refresh($commande, LockMode::PESSIMISTIC_WRITE);
                $ancienStatut = $commande->getStatus();

                $blocages = $this->workflow->buildTransitionBlockerList($commande, $transition);
                if (!$blocages->isEmpty()) {
                    throw new TransitionImpossibleException(iterator_to_array($blocages)[0]->getMessage());
                }

                $this->workflow->apply($commande, $transition);
            });
        } catch (RetryableException $exception) {
            throw new TransitionImpossibleException('L\'opération n\'a pas pu être traitée (opération simultanée) : réessayez dans un instant.', 0, $exception);
        }

        $this->journaliser('Transition de commande appliquée par l\'administration.', $commande, $ancienStatut, ['transition' => $transition]);
    }

    /** Vrai si la transition est possible (affichage des actions). */
    public function peutAppliquer(Order $commande, string $transition): bool
    {
        return \in_array($transition, self::TRANSITIONS_AUTORISEES, true) && $this->workflow->can($commande, $transition);
    }

    /**
     * Paiement constaté hors passerelle : délègue à PaiementService::confirmer() (verrou, idempotence, garde de stock,
     * décrémentation anti-survente et email en outbox, comme un paiement client).
     *
     * @throws \App\Exception\PaiementImpossibleException
     */
    public function marquerPayee(Order $commande): void
    {
        $ancienStatut = $commande->getStatus();
        $reference = 'MANUEL-'.bin2hex(random_bytes(8));

        $this->paiementService->confirmer($commande, $reference);

        $this->journaliser('Paiement manuel enregistré par l\'administration.', $commande, $ancienStatut, ['reference' => $reference]);
    }

    /**
     * Journal d'audit (canal « admin ») : administrateur, commande, ancien et nouvel état.
     *
     * @param array<string, mixed> $contexte
     */
    private function journaliser(string $message, Order $commande, ?OrderStatus $ancienStatut, array $contexte): void
    {
        $administrateur = $this->security->getUser();

        $this->logger->info($message, $contexte + [
            'administrateur' => $administrateur instanceof User ? $administrateur->getId()->toRfc4122() : null,
            'commande' => $commande->getId()->toRfc4122(),
            'ancienStatut' => $ancienStatut?->value,
            'nouveauStatut' => $commande->getStatus()->value,
        ]);
    }
}
