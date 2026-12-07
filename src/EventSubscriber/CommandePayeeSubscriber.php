<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Exception\StockInsuffisantException;
use App\Mail\ConfirmationCommandeEmail;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets de la transition « pay » (ADR 0004), dans la transaction ouverte par PaiementService :
 * décrémentation du stock (anti-survente) puis email de confirmation placé en file (outbox Doctrine).
 */
final class CommandePayeeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ProductRepository $produits,
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly ConfirmationCommandeEmail $confirmation,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.completed.pay' => [
                ['decrementerStock', 10],
                ['envoyerConfirmation', -10],
            ],
        ];
    }

    /**
     * @throws \LogicException              hors transaction (statut, stock et email ne doivent pas être validés séparément)
     * @throws StockInsuffisantException    si une ligne ne peut plus être servie : toute la transaction est annulée
     */
    public function decrementerStock(CompletedEvent $evenement): void
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('La transition « pay » doit être appliquée dans une transaction (PaiementService::confirmer()).');
        }

        $commande = $this->commande($evenement);
        $lignes = $commande->getItems()->toArray();
        // Ordre de verrouillage constant : pas d'interblocage entre deux paiements croisés.
        usort($lignes, static fn (OrderItem $a, OrderItem $b): int => strcmp(
            $a->getProduct()?->getId()->toRfc4122() ?? '',
            $b->getProduct()?->getId()->toRfc4122() ?? '',
        ));

        foreach ($lignes as $ligne) {
            $produit = $ligne->getProduct();
            if (null === $produit || !$this->produits->decrementerStock($produit->getId(), $ligne->getQuantity())) {
                throw new StockInsuffisantException(\sprintf('Stock insuffisant pour « %s ».', $ligne->getProductName()));
            }
            // L'UPDATE de masse contourne l'identity map : on resynchronise l'entité déjà chargée.
            $this->entityManager->refresh($produit);
        }
    }

    public function envoyerConfirmation(CompletedEvent $evenement): void
    {
        $this->mailer->send($this->confirmation->creer($this->commande($evenement)));
    }

    private function commande(CompletedEvent $evenement): Order
    {
        $commande = $evenement->getSubject();
        if (!$commande instanceof Order) {
            throw new \LogicException('Le sujet du workflow « order_process » doit être une commande.');
        }

        return $commande;
    }
}
