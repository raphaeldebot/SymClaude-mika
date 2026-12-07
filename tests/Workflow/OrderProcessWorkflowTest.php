<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\PostalAddress;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Workflow;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Intégration du workflow « order_process » : sans base de données. */
final class OrderProcessWorkflowTest extends KernelTestCase
{
    private function workflow(): WorkflowInterface
    {
        /** @var WorkflowInterface */
        return self::getContainer()->get('state_machine.order_process');
    }

    private function commande(): Order
    {
        $utilisateur = (new User())->setEmail('c@example.com')->setFirstName('A')->setLastName('B');
        $produit = (new Product())->setCategory(new Category())->setName('Ocarina')->setDescription('d')->setPriceInCents(1000)->setStock(5);
        $commande = new Order($utilisateur, new PostalAddress('Ada Lovelace', '1 rue des Flûtes', null, '1000', 'Bruxelles', 'BE'));
        $commande->addItem($produit, 1);

        return $commande;
    }

    public function testParcoursNominal(): void
    {
        self::bootKernel();
        $commande = $this->commande();

        foreach (['checkout' => OrderStatus::PendingPayment, 'pay' => OrderStatus::Paid, 'ship' => OrderStatus::Shipped, 'refund' => OrderStatus::Refunded] as $transition => $attendu) {
            // « pay » déclenche stock et email, qui exigent une transaction : hors périmètre de ce test.
            $this->workflow()->apply($commande, $transition, [Workflow::DISABLE_COMPLETED_EVENT => true]);
            self::assertSame($attendu, $commande->getStatus());
        }
    }

    public function testAddItemRefuseUneCommandeQuiNEstPlusUnPanier(): void
    {
        self::bootKernel();
        $commande = $this->commande();
        $this->workflow()->apply($commande, 'checkout');

        $this->expectException(\LogicException::class);
        $commande->addItem((new Product())->setCategory(new Category())->setName('Autre')->setDescription('d')->setPriceInCents(500)->setStock(5), 1);
    }

    public function testAnnulationDepuisPaiementEnAttente(): void
    {
        self::bootKernel();
        $commande = $this->commande();
        $this->workflow()->apply($commande, 'checkout');
        $this->workflow()->apply($commande, 'cancel');

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
    }

    public function testTransitionsInterdites(): void
    {
        self::bootKernel();
        $commande = $this->commande();

        self::assertFalse($this->workflow()->can($commande, 'pay'));
        self::assertFalse($this->workflow()->can($commande, 'ship'));
        self::assertFalse($this->workflow()->can($commande, 'refund'));

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->apply($commande, 'pay');
    }

    public function testCheckoutRefuseSurUneCommandeVide(): void
    {
        self::bootKernel();
        $utilisateur = (new User())->setEmail('c@example.com')->setFirstName('A')->setLastName('B');
        $commandeVide = new Order($utilisateur, new PostalAddress('Ada Lovelace', '1 rue des Flûtes', null, '1000', 'Bruxelles', 'BE'));

        self::assertFalse($this->workflow()->can($commandeVide, 'checkout'), 'Une commande vide ne peut pas passer en attente de paiement.');
        $blocages = $this->workflow()->buildTransitionBlockerList($commandeVide, 'checkout');
        self::assertFalse($blocages->isEmpty());
        $messages = array_map(static fn ($blocage): string => $blocage->getMessage(), iterator_to_array($blocages));
        self::assertContains('La commande ne contient aucun article.', $messages);
        $codes = array_map(static fn ($blocage): string => $blocage->getCode(), iterator_to_array($blocages));
        self::assertContains('commande_vide', $codes);
        self::assertSame(OrderStatus::Cart, $commandeVide->getStatus());
    }

    public function testLibellesTraduits(): void
    {
        self::bootKernel();
        $traducteur = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame('En attente de paiement', OrderStatus::PendingPayment->trans($traducteur));
    }
}
