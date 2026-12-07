<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaiementControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function commande(User $client, OrderStatus $statut = OrderStatus::PendingPayment, ?Product $produit = null): Order
    {
        return OrderFactory::new()
            ->avecLignes([[$produit ?? ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]), 2]], $statut)
            ->create(['user' => $client]);
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /** @return array{KernelBrowser, Order, Product} */
    private function sur(): array
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
        $commande = $this->commande($utilisateur, produit: $produit);
        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());

        return [$client, $commande, $produit];
    }

    public function testLaPageDeLaCommandeProposeLePaiement(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $commande = $this->commande($utilisateur);

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());
        $client->submitForm('Procéder au paiement');

        self::assertResponseRedirects('/paiement-factice/'.$commande->getId()->toRfc4122());
    }

    public function testEcranDeLaBanqueFactice(): void
    {
        [, $commande] = $this->sur();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Banque factice');
        self::assertSelectorTextContains('body', "30,00\u{00A0}€");
        self::assertSelectorNotExists('input[name*="card"], input[name*="carte"]');
        self::assertSelectorCount(3, '.actions-paiement button');
    }

    public function testLaBanqueFacticeRepond404QuandLInterrupteurEstFaux(): void
    {
        $_ENV['PAIEMENT_FACTICE_AUTORISE'] = '0';
        try {
            $client = static::createClient();
            $utilisateur = UserFactory::createOne();
            $client->loginUser($utilisateur);
            $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
            $commande = $this->commande($utilisateur, produit: $produit);

            $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
            self::assertResponseStatusCodeSame(404);

            self::assertSame('pending_payment', $this->statut($commande));
            self::assertSame(5, $this->stock($produit));
        } finally {
            $_ENV['PAIEMENT_FACTICE_AUTORISE'] = 'true';
        }
    }

    public function testSimulerSucces(): void
    {
        [$client, $commande, $produit] = $this->sur();

        $client->submitForm('Simuler Succès');

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit));
        $client->followRedirect();
        self::assertSelectorExists('.flash-success');
        self::assertSelectorTextContains('body', 'Payée');
        self::assertSelectorNotExists('form[action$="/paiement"]');
    }

    public function testSimulerEchecLaisseLaCommandeEnAttente(): void
    {
        [$client, $commande, $produit] = $this->sur();

        $client->submitForm('Simuler Échec (fonds insuffisants)');

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');
        self::assertSelectorExists('form[action$="/paiement"]', 'Le client peut réessayer.');
    }

    public function testSimulerAbandonAnnuleLaCommande(): void
    {
        [$client, $commande, $produit] = $this->sur();

        $client->submitForm('Simuler Abandon');

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
    }

    public function testCommandeDAutruiRepond404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $commande = $this->commande(UserFactory::createOne());

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testCommandeDejaPayeeRepond404(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $commande = $this->commande($utilisateur, OrderStatus::Paid);

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne());

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/connexion');
    }

    public function testJetonCsrfInvalideRefuseLePaiement(): void
    {
        [$client, $commande] = $this->sur();

        $client->request('POST', '/paiement-factice/'.$commande->getId()->toRfc4122().'/succes', ['_csrf_token' => 'jeton-invalide']);

        self::assertSame('pending_payment', $this->statut($commande));
    }
}
