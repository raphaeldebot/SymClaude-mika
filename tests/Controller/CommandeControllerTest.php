<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Twig\Components\AddToCartButtonComponent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CommandeControllerTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const BOUTON = 'Commander avec obligation de paiement';

    /** @return array<string, string> */
    private function saisieValide(): array
    {
        return [
            'nomDestinataire' => 'Ada Lovelace',
            'ligne1' => '12 rue des Flûtes',
            'ligne2' => 'Boîte 4',
            'codePostal' => '1000',
            'ville' => 'Bruxelles',
            'pays' => 'BE',
        ];
    }

    private function ajouterAuPanier(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        $this->createLiveComponent(AddToCartButtonComponent::class, ['produitId' => $produit->getId()->toRfc4122()], $client)
            ->set('quantite', $quantite)
            ->call('ajouter');
        // Le helper Live désactive la capture des exceptions : on la rétablit pour observer les vraies réponses d'erreur.
        $client->catchExceptions(true);
    }

    private function nombreDeCommandes(): int
    {
        return \count(static::getContainer()->get(OrderRepository::class)->findAll());
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array{KernelBrowser, User, Product} client connecté avec un produit au panier */
    private function clientAvecPanier(int $prix = 2500, int $quantite = 2): array
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['firstName' => 'Ada', 'lastName' => 'Lovelace']);
        $produit = ProductFactory::createOne(['priceInCents' => $prix, 'name' => 'Ocarina alto', 'stock' => 10]);
        $client->loginUser($utilisateur);
        $this->ajouterAuPanier($client, $produit, $quantite);

        return [$client, $utilisateur, $produit];
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion');
    }

    public function testPanierVideRedirigeVersLePanier(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/commande');

        self::assertResponseRedirects('/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre panier est vide');
    }

    public function testAffichageDuRecapitulatifEtDuFormulaire(): void
    {
        [$client] = $this->clientAvecPanier(prix: 1999, quantite: 3);
        $client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.lignes-panier', 'Ocarina alto');
        self::assertSelectorTextContains('.recap-panier', "59,97\u{00A0}€");
        self::assertInputValueSame('nomDestinataire', 'Ada Lovelace', 'Le nom du client est prérempli.');
        self::assertSelectorExists('input[name="_csrf_token"]');
        self::assertSelectorExists('input[name="empreintePanier"]');
        self::assertSelectorTextContains('#pays option[selected]', 'Belgique');
    }

    public function testSaisieValideCreeLaCommandeEtVideLePanier(): void
    {
        [$client, $utilisateur] = $this->clientAvecPanier(prix: 2599, quantite: 2);
        $client->request('GET', '/commande');
        $client->submitForm(self::BOUTON, $this->saisieValide());

        self::assertResponseStatusCodeSame(303);
        $commandes = static::getContainer()->get(OrderRepository::class)->findAll();
        self::assertCount(1, $commandes);
        $commande = $commandes[0];
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertTrue($commande->getUser()->getId()->equals($utilisateur->getId()));
        self::assertSame(5198, $commande->getTotalInCents());
        self::assertSame('Boîte 4', $commande->getShippingAddress()->getLine2());
        self::assertResponseRedirects('/paiement-factice/'.$commande->getId()->toRfc4122());

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Banque factice');

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertSelectorTextContains('body', 'Ocarina alto');
        self::assertSelectorTextContains('body', 'En attente de paiement');

        $client->request('GET', '/commande');
        self::assertResponseRedirects('/panier', null, 'Le panier est vidé après la commande.');
    }

    public function testSaisieInvalideAffiche422AvecErreursEtValeursConservees(): void
    {
        [$client] = $this->clientAvecPanier();
        $client->request('GET', '/commande');
        $client->submitForm(self::BOUTON, ['codePostal' => '100', 'ville' => 'Liège', 'nomDestinataire' => '  ', 'ligne1' => '5 rue Neuve']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#erreur-codePostal', 'Le code postal n\'est pas valide');
        self::assertSelectorTextContains('#erreur-nomDestinataire', 'Le nom du destinataire est obligatoire.');
        self::assertSelectorNotExists('#erreur-ville');
        self::assertInputValueSame('ville', 'Liège');
        self::assertInputValueSame('ligne1', '5 rue Neuve');
        self::assertInputValueSame('codePostal', '100');
        self::assertSelectorExists('input[name="empreintePanier"]', 'Le formulaire reste soumettable.');
        self::assertSelectorTextContains('.lignes-panier', 'Ocarina alto');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testPaysHorsListeRefuse(): void
    {
        [$client] = $this->clientAvecPanier();
        $crawler = $client->request('GET', '/commande');
        $formulaire = $crawler->selectButton(self::BOUTON)->form($this->saisieValide());
        // La liste déroulante n'offre que la Belgique : on forge une valeur hors liste.
        $formulaire->disableValidation()['pays']->setValue('FR');
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#erreur-pays', 'Nous ne livrons pas dans ce pays.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testPanierModifieAffiche409(): void
    {
        [$client, , $produit] = $this->clientAvecPanier(prix: 1000, quantite: 1);
        $client->request('GET', '/commande');

        $this->em()->createQuery('UPDATE '.Product::class.' p SET p.priceInCents = 1500 WHERE p.id = :id')
            ->setParameter('id', $produit->getId(), 'uuid')
            ->execute();

        $client->submitForm(self::BOUTON, $this->saisieValide());

        self::assertResponseStatusCodeSame(409);
        self::assertSelectorExists('.flash-warning');
        self::assertSelectorTextContains('.recap-panier', "15,00\u{00A0}€");
        self::assertInputValueSame('ville', 'Bruxelles', 'L\'adresse saisie est conservée.');
        self::assertSame(0, $this->nombreDeCommandes());

        // Après vérification du récapitulatif, la nouvelle confirmation aboutit.
        $client->submitForm(self::BOUTON, $this->saisieValide());
        self::assertResponseStatusCodeSame(303);
        self::assertSame(1500, static::getContainer()->get(OrderRepository::class)->findAll()[0]->getTotalInCents());
    }

    public function testJetonCsrfInvalide(): void
    {
        [$client] = $this->clientAvecPanier();
        $client->request('GET', '/commande');
        $client->submitForm(self::BOUTON, $this->saisieValide() + ['_csrf_token' => 'jeton-invalide']);

        // Comportement constaté : le jeton refusé aboutit à une redirection vers la connexion (cf. SecuriteControllerTest).
        self::assertResponseRedirects('/connexion');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');

        // Le panier est intact : la page de commande l'affiche toujours.
        $client->request('GET', '/commande');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.lignes-panier', 'Ocarina alto');
    }

    public function testLePanierProposeLeLienVersLaCommande(): void
    {
        [$client] = $this->clientAvecPanier();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('a[href="/commande"]', 'Passer la commande');
    }

    public function testCommandeEnDoubleSansPanierRedirigeVersLePanier(): void
    {
        [$client] = $this->clientAvecPanier();
        $client->request('GET', '/commande');
        $formulaire = $client->getCrawler()->selectButton(self::BOUTON)->form($this->saisieValide());
        $client->submit($formulaire);
        self::assertResponseStatusCodeSame(303);

        // Renvoi du même formulaire (double clic, retour arrière) : le panier est vide.
        $client->submit($formulaire);
        self::assertResponseRedirects('/panier');
        self::assertSame(1, $this->nombreDeCommandes(), 'Une seule commande doit exister.');
    }

    public function testLimiteHoraireDeCommandesParUtilisateur(): void
    {
        [$client, $utilisateur] = $this->clientAvecPanier();
        $client->request('GET', '/commande');
        $csrf = $client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $empreinte = $client->getCrawler()->filter('input[name="empreintePanier"]')->attr('value');

        // Épuise la limite (10 par heure) de cet utilisateur sur le limiteur réel.
        $limiteur = static::getContainer()->get('limiter.commande')->create($utilisateur->getId()->toRfc4122());
        $limiteur->consume(10);

        $client->request('POST', '/commande', $this->saisieValide() + ['_csrf_token' => $csrf, 'empreintePanier' => $empreinte]);

        self::assertResponseRedirects('/panier');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée au-delà de la limite.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'trop de commandes');
    }
}
