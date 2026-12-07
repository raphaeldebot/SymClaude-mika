<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\PostalAddress;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\Workflow;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Le statut n'est jamais affecté directement : il passe par le workflow « order_process ».
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    /** Transitions à appliquer depuis le panier pour atteindre chaque statut. */
    private const PARCOURS = [
        'cart' => [],
        'pending_payment' => ['checkout'],
        'paid' => ['checkout', 'pay'],
        'shipped' => ['checkout', 'pay', 'ship'],
        'cancelled' => ['checkout', 'cancel'],
        'refunded' => ['checkout', 'pay', 'refund'],
    ];

    public function __construct(
        #[Autowire(service: 'state_machine.order_process')]
        private readonly WorkflowInterface $workflow,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'shippingAddress' => self::adresseFictive(),
        ];
    }

    /** Adresse belge fictive (le seul pays livré). */
    private static function adresseFictive(): PostalAddress
    {
        [$codePostal, $ville] = self::faker()->randomElement([['1000', 'Bruxelles'], ['4000', 'Liège'], ['5000', 'Namur']]);

        return new PostalAddress(
            self::faker()->name(),
            self::faker()->numberBetween(1, 120).' rue des Flûtes',
            null,
            $codePostal,
            $ville,
            'BE',
        );
    }

    /**
     * Ajoute des lignes (snapshot du produit) puis amène la commande au statut voulu via le workflow.
     *
     * @param list<array{Product, int}> $lignes paires [produit, quantité]
     */
    public function avecLignes(array $lignes, OrderStatus $statut = OrderStatus::Cart): static
    {
        return $this->afterInstantiate(function (Order $commande) use ($lignes, $statut): void {
            foreach ($lignes as [$produit, $quantite]) {
                $commande->addItem($produit, $quantite);
            }
            foreach (self::PARCOURS[$statut->value] as $transition) {
                if ('pay' === $transition) {
                    $commande->recordPayment('DEMO-'.bin2hex(random_bytes(6)));
                }
                // Historique de démo : sans effets de bord (ni stock décrémenté, ni email), ADR 0004.
                $this->workflow->apply($commande, $transition, [Workflow::DISABLE_COMPLETED_EVENT => true]);
            }
        });
    }
}
