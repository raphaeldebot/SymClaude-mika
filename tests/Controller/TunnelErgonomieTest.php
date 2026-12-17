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
use App\Twig\Components\AddToCartButtonComponent;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 8 : ergonomie du tunnel (indicateur d'étapes, erreurs accessibles, issues du paiement, badges de statut). */
final class TunnelErgonomieTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function ajouterAuPanier(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122()], $client)
            ->set('quantite', $quantite)
            ->call('ajouter');
        $client->catchExceptions(true);
    }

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

    private function messagesEnAttente(): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    private function assertEtape(Crawler $crawler, string $libelle): void
    {
        self::assertCount(1, $crawler->filter('ol[aria-label="Étapes de la commande"]'));
        self::assertCount(4, $crawler->filter('ol[aria-label="Étapes de la commande"] > li'));
        $courantes = $crawler->filter('[aria-current="step"]');
        self::assertCount(1, $courantes, 'Une seule étape courante.');
        self::assertStringContainsString($libelle, $courantes->text());
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)), 'Ids uniques.');
    }

    public function testEtapePanierSurPanierVide(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        $this->assertEtape($crawler, 'Panier');
        self::assertSelectorExists('.panier-vide a.bouton[href="/catalogue"]');
    }

    public function testEtapesSurPanierCommandeEtPaiement(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]));

        $this->assertEtape($client->request('GET', '/panier'), 'Panier');
        $this->assertEtape($client->request('GET', '/commande'), 'Livraison');

        $commande = $this->commande($utilisateur);
        $this->assertEtape($client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122()), 'Paiement');
        self::assertSelectorTextContains('.flash-warning', "Paiement fictif, aucune somme n'est débitée");
        self::assertSelectorCount(3, '.actions-paiement button');
        self::assertSelectorCount(3, '.scenario-paiement h3');
    }

    public function testEtapesSurLaFicheDeLaCommande(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);

        $enAttente = $this->commande($utilisateur);
        $this->assertEtape($client->request('GET', '/compte/commandes/'.$enAttente->getId()->toRfc4122()), 'Paiement');
        self::assertSelectorTextContains('.bloc-issue', 'Paiement en attente');
        self::assertSelectorExists('form[action$="/paiement"]');

        $payee = $this->commande($utilisateur, OrderStatus::Paid);
        $this->assertEtape($client->request('GET', '/compte/commandes/'.$payee->getId()->toRfc4122()), 'Confirmation');
        self::assertSelectorTextContains('.bloc-issue', 'Paiement accepté (simulation)');

        $annulee = $this->commande($utilisateur, OrderStatus::Cancelled);
        $crawler = $client->request('GET', '/compte/commandes/'.$annulee->getId()->toRfc4122());
        self::assertCount(0, $crawler->filter('[aria-current="step"]'));
        self::assertSelectorTextContains('.bloc-issue', 'Commande annulée');
        self::assertSelectorExists('.bloc-issue a[href="/catalogue"]');
    }

    public function testStockFaibleSignaleDansLePanier(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['name' => 'Ocarina rare', 'stock' => 2, 'priceInCents' => 1000]));

        $client->request('GET', '/panier');

        self::assertSelectorTextContains('.ligne-stock-faible', 'Plus que 2 en stock');
    }

    public function testErreursDeLAdresseAccessibles(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]));
        $client->request('GET', '/commande');
        $crawler = $client->submitForm('Commander avec obligation de paiement', ['codePostal' => '100', 'ville' => 'Liège', 'nomDestinataire' => '  ', 'ligne1' => '5 rue Neuve']);

        self::assertResponseStatusCodeSame(422);
        $this->assertEtape($crawler, 'Livraison');
        self::assertSelectorExists('#codePostal[inputmode="numeric"]');
        self::assertSame('\d{4}', $crawler->filter('#codePostal')->attr('pattern'));
        self::assertSelectorExists('#nomDestinataire[aria-invalid="true"][aria-describedby~="erreur-nomDestinataire"][autofocus]');
        self::assertSelectorExists('#codePostal[aria-invalid="true"][aria-describedby~="erreur-codePostal"]');
        self::assertSelectorNotExists('#codePostal[autofocus]');
        self::assertSelectorNotExists('#ville[aria-invalid]');
        self::assertSelectorExists('#erreur-codePostal[role="alert"]');
        self::assertSelectorExists('.resume-erreurs[role="alert"] a[href="#nomDestinataire"]');
        self::assertSelectorExists('.resume-erreurs a[href="#codePostal"]');
        self::assertSelectorTextContains('.resume-erreurs', '2 erreurs');
    }

    public function testAutocompleteDeLAdresseDeLivraison(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 10, 'priceInCents' => 1000]));
        $crawler = $client->request('GET', '/commande');

        $attendus = [
            'nomDestinataire' => 'shipping name',
            'ligne1' => 'shipping address-line1',
            'ligne2' => 'shipping address-line2',
            'codePostal' => 'shipping postal-code',
            'ville' => 'shipping address-level2',
            'pays' => 'shipping country',
        ];
        foreach ($attendus as $id => $jeton) {
            self::assertSame($jeton, $crawler->filter('#'.$id)->attr('autocomplete'), $id);
            self::assertCount(1, $crawler->filter('label[for="'.$id.'"]'), $id);
        }
        self::assertSelectorExists('form[data-controller~="soumission"] button[type="submit"][data-soumission-target="bouton"]');
        self::assertSelectorExists('#ligne2:not([required])');
    }

    public function testScenarioSuccesPayeStockDecompteEtEmailEnOutbox(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1500]);
        $commande = $this->commande($utilisateur, produit: $produit);
        $avant = $this->messagesEnAttente();

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
        $client->submitForm('Simuler Succès');

        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]));
        self::assertSame($avant + 1, $this->messagesEnAttente(), "L'email de confirmation est placé en outbox.");
        $crawler = $client->followRedirect();
        $this->assertEtape($crawler, 'Confirmation');
        self::assertSelectorExists('.flash-success');
        self::assertSelectorTextContains('.bloc-issue-succes', 'Paiement accepté (simulation)');
    }

    public function testScenarioEchecGardeLaCommandeEnAttente(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $commande = $this->commande($utilisateur);

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
        $client->submitForm('Simuler Échec (fonds insuffisants)');
        $client->followRedirect();

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSelectorTextContains('.flash-error', 'Paiement refusé : fonds insuffisants (simulation)');
        self::assertSelectorExists('form[action$="/paiement"] button');
    }

    public function testScenarioAbandonAnnuleLaCommande(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $commande = $this->commande($utilisateur);

        $client->request('GET', '/paiement-factice/'.$commande->getId()->toRfc4122());
        $client->submitForm('Simuler Abandon');
        $client->followRedirect();

        self::assertSame('cancelled', $this->statut($commande));
        self::assertSelectorTextContains('.flash-warning', 'Paiement abandonné');
        self::assertSelectorTextContains('.bloc-issue-annulee', 'Commande annulée');
    }

    public function testBadgesDeStatutAvecLibelleDansLHistorique(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $this->commande($utilisateur, OrderStatus::PendingPayment);
        $this->commande($utilisateur, OrderStatus::Paid);
        $this->commande($utilisateur, OrderStatus::Cancelled);

        $crawler = $client->request('GET', '/compte/commandes');

        $badges = $crawler->filter('.tableau-commandes .statut');
        self::assertCount(3, $badges);
        $joints = implode('|', $badges->each(static fn (Crawler $n): string => trim($n->text())));
        self::assertStringContainsString('En attente de paiement', $joints);
        self::assertStringContainsString('Payée', $joints);
        self::assertStringContainsString('Annulée', $joints);
        self::assertCount(3, $badges->filter('.statut-picto[aria-hidden="true"]'), 'Le pictogramme est décoratif : le libellé porte le sens.');
    }
}
