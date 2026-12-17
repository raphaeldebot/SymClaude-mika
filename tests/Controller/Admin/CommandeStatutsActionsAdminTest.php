<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 13 : badges de statut, libellés des deux e-mails, snapshots en lecture seule, actions = transitions du workflow. */
final class CommandeStatutsActionsAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function commande(OrderStatus $statut): Order
    {
        return OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500, 'name' => 'Ocarina de test']), 2]], $statut)
            ->create();
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function statuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[DataProvider('statuts')]
    public function testBadgeEtLibelleDuStatutSurLaListeEtLaFiche(OrderStatus $statut): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande($statut);
        $libelle = $statut->trans(static::getContainer()->get(TranslatorInterface::class), 'fr');
        self::assertNotSame('order.status.'.$statut->value, $libelle, 'Le libellé doit être traduit.');

        foreach (['/admin/order', '/admin/order/'.$commande->getId()->toRfc4122()] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('.badge-statut.badge-statut--'.$statut->value, $url);
            self::assertSelectorTextContains('.badge-statut--'.$statut->value, $libelle);
        }
    }

    public function testLesSixStatutsOntSixClassesDistinctes(): void
    {
        $classes = array_map(static fn (OrderStatus $s): string => 'badge-statut--'.$s->value, OrderStatus::cases());

        self::assertCount(6, array_unique($classes));
    }

    public function testListeAvecReferenceClientTotalEtPaiement(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order');

        self::assertResponseIsSuccessful();
        $texte = $client->getCrawler()->filter('table')->text();
        self::assertStringContainsString('CMD-', $texte);
        self::assertStringContainsString($commande->getUser()->getEmail(), $texte);
        self::assertStringContainsString('DEMO-', $texte);
        self::assertStringContainsString('Démo', $texte);
    }

    public function testLesDeuxEmailsSontDistingues(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);
        static::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE customer_order SET customer_email = ? WHERE id = ?',
            ['archive@exemple.test', $commande->getId()->toBinary()],
        );
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $texte = $client->getCrawler()->filter('body')->text();
        self::assertStringContainsString('Compte client (actuel)', $texte);
        self::assertStringContainsString('E-mail saisi à la commande (archive)', $texte);
        self::assertStringContainsString($commande->getUser()->getEmail(), $texte);
        self::assertStringContainsString('archive@exemple.test', $texte);
    }

    public function testLesSnapshotsNeSontPasModifiables(): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ocarina de test');
        self::assertSelectorNotExists('[name^="Order["]');
        self::assertSelectorNotExists('[name*="customerEmail"]');
        self::assertSelectorNotExists('[name*="unitPrice"]');
        self::assertSelectorNotExists('[name*="productName"]');
        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/edit');
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404, 405, 302]);
    }

    /** @return iterable<string, array{OrderStatus, list<string>}> */
    public static function actionsParStatut(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, ['Annuler la commande']];
        yield 'pending_payment' => [OrderStatus::PendingPayment, ['Annuler la commande', 'Marquer comme payée']];
        yield 'paid' => [OrderStatus::Paid, ['Expédier la commande', 'Rembourser la commande']];
        yield 'shipped' => [OrderStatus::Shipped, ['Rembourser la commande']];
        yield 'cancelled' => [OrderStatus::Cancelled, []];
        yield 'refunded' => [OrderStatus::Refunded, []];
    }

    /** @param list<string> $attendues */
    #[DataProvider('actionsParStatut')]
    public function testLesActionsAfficheesCorrespondentAuWorkflow(OrderStatus $statut, array $attendues): void
    {
        $client = $this->connecterAdmin();
        $commande = $this->commande($statut);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $affichees = $client->getCrawler()->filter('.actions-commande a')->each(static fn ($noeud): string => trim($noeud->text()));
        sort($affichees);
        sort($attendues);
        self::assertSame($attendues, $affichees);
        if ([] === $attendues) {
            self::assertSelectorTextContains('.actions-commande--vide', 'Aucune action possible dans cet état');
        } else {
            self::assertSelectorNotExists('.actions-commande--vide');
        }
    }

    public function testUnClientSimpleEstRefuse(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $commande = $this->commande(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/order');
        self::assertResponseStatusCodeSame(403);
    }
}
