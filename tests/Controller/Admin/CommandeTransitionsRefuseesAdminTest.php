<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Transitions d'administration : autorisées, refusées (commande inchangée), pages en lecture seule et badges d'origine. */
final class CommandeTransitionsRefuseesAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function statut(\App\Entity\Order $commande): string
    {
        return (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(\App\Entity\Product $produit): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /** @return array{\Symfony\Bundle\FrameworkBundle\KernelBrowser, \App\Entity\Order, \App\Entity\Product} */
    private function preparer(OrderStatus $statut): array
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], $statut)->create();

        return [$client, $commande, $produit];
    }

    /** @return iterable<string, array{OrderStatus, string, string}> */
    public static function transitionsRefusees(): iterable
    {
        yield 'ship depuis pending_payment' => [OrderStatus::PendingPayment, 'ship', 'pending_payment'];
        yield 'ship depuis cancelled' => [OrderStatus::Cancelled, 'ship', 'cancelled'];
        yield 'ship depuis refunded' => [OrderStatus::Refunded, 'ship', 'refunded'];
        yield 'cancel depuis paid' => [OrderStatus::Paid, 'cancel', 'paid'];
        yield 'cancel depuis shipped' => [OrderStatus::Shipped, 'cancel', 'shipped'];
        yield 'refund depuis pending_payment' => [OrderStatus::PendingPayment, 'refund', 'pending_payment'];
        yield 'refund depuis cancelled' => [OrderStatus::Cancelled, 'refund', 'cancelled'];
    }

    #[DataProvider('transitionsRefusees')]
    public function testUneTransitionRefuseeLaisseLaCommandeInchangee(OrderStatus $depart, string $transition, string $attendu): void
    {
        [$client, $commande, $produit] = $this->preparer($depart);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/'.$transition);
        $client->submitForm('Confirmer');

        self::assertResponseStatusCodeSame(303);
        self::assertSame($attendu, $this->statut($commande), 'La commande doit rester dans son état.');
        self::assertSame(5, $this->stock($produit));
    }

    /** @return iterable<string, array{OrderStatus, string, string}> */
    public static function transitionsAutorisees(): iterable
    {
        yield 'cancel depuis pending_payment' => [OrderStatus::PendingPayment, 'cancel', 'cancelled'];
        yield 'refund depuis paid' => [OrderStatus::Paid, 'refund', 'refunded'];
        yield 'refund depuis shipped' => [OrderStatus::Shipped, 'refund', 'refunded'];
    }

    #[DataProvider('transitionsAutorisees')]
    public function testTransitionsAutoriseesSansRemiseEnStock(OrderStatus $depart, string $transition, string $attendu): void
    {
        [$client, $commande, $produit] = $this->preparer($depart);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/'.$transition);
        $client->submitForm('Confirmer');

        self::assertResponseStatusCodeSame(303);
        self::assertSame($attendu, $this->statut($commande));
        self::assertSame(5, $this->stock($produit), 'Aucune remise en stock automatique.');
    }

    #[DataProvider('actionsInterdites')]
    public function testCreationEditionEtSuppressionDeCommandeSontRefusees(string $methode, string $suffixe): void
    {
        [$client, $commande] = $this->preparer(OrderStatus::Paid);

        $client->request($methode, '/admin/order/'.('' === $suffixe ? 'new' : $commande->getId()->toRfc4122().$suffixe));

        self::assertContains($client->getResponse()->getStatusCode(), [403, 404, 405, 302], 'L\'action doit être refusée.');
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(1, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM customer_order'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function actionsInterdites(): iterable
    {
        yield 'new' => ['GET', ''];
        yield 'edit' => ['GET', '/edit'];
        yield 'delete' => ['POST', '/delete'];
    }

    public function testAucunChampStatutDansLaFicheNiLaListe(): void
    {
        [$client, $commande] = $this->preparer(OrderStatus::Paid);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="status"]');

        $client->request('GET', '/admin/order');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form [name*="[status]"]');
    }

    /** @return iterable<string, array{string, string}> */
    public static function origines(): iterable
    {
        yield 'FAKE-' => ['FAKE-abc123', 'Simulé'];
        yield 'MANUEL-' => ['MANUEL-0123456789abcdef', 'Manuel'];
        yield 'DEMO-' => ['DEMO-abc123', 'Démo'];
    }

    #[DataProvider('origines')]
    public function testBadgeDOrigineDuPaiement(string $reference, string $libelle): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]], OrderStatus::Paid)->create();
        static::getContainer()->get(Connection::class)->executeStatement('UPDATE customer_order SET payment_reference = ? WHERE id = ?', [$reference, $commande->getId()->toBinary()]);
        // L'entité créée par Foundry reste dans l'identity map : on la vide pour relire la base.
        static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->clear();

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $libelle);

        $client->request('GET', '/admin/order');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $libelle);
    }
}
