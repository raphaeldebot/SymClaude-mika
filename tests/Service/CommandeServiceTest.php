<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ValidationCommande;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\PanierModifieException;
use App\Exception\PanierVideException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\CommandeService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CommandeServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();
        // Sans requête HTTP, toutes les commandes partagent la clé IP « inconnue » : quota remis à zéro.
        self::getContainer()->get('cache.rate_limiter')->clear();
        $this->preparerSession();
    }

    /** Branche une session en mémoire sur la pile de requêtes du noyau courant. */
    private function preparerSession(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        self::getContainer()->get(RequestStack::class)->push($requete);
    }

    private function service(): CommandeService
    {
        return self::getContainer()->get(CommandeService::class);
    }

    private function panier(): CartService
    {
        return self::getContainer()->get(CartService::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function donnees(string $empreinte, string $nom = '  Ada Lovelace '): ValidationCommande
    {
        return new ValidationCommande($nom, ' 12 rue des Flûtes', '', '1000', 'Bruxelles', 'BE', $empreinte);
    }

    public function testCommandeNominale(): void
    {
        $client = UserFactory::createOne(['email' => 'ada@example.com']);
        $a = ProductFactory::createOne(['priceInCents' => 1999, 'name' => 'Ocarina alto', 'stock' => 10]);
        $b = ProductFactory::createOne(['priceInCents' => 350, 'name' => 'Pipeau', 'stock' => 10]);
        $this->panier()->ajouter($a->getId(), 3);
        $this->panier()->ajouter($b->getId(), 2);

        $recap = $this->service()->preparer();
        $commande = $this->service()->passer($client, $this->donnees($recap->empreinte));

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame('ada@example.com', $commande->getCustomerEmail());
        $adresse = $commande->getShippingAddress();
        self::assertSame('Ada Lovelace', $adresse->getRecipientName(), 'L\'adresse est normalisée.');
        self::assertSame('12 rue des Flûtes', $adresse->getLine1());
        self::assertNull($adresse->getLine2());
        self::assertSame('BE', $adresse->getCountryCode());

        self::assertCount(2, $commande->getItems());
        $lignes = [];
        foreach ($commande->getItems() as $ligne) {
            $lignes[$ligne->getProductName()] = $ligne;
        }
        self::assertSame(1999, $lignes['Ocarina alto']->getUnitPriceInCents());
        self::assertSame(3, $lignes['Ocarina alto']->getQuantity());
        self::assertSame(5997, $lignes['Ocarina alto']->getLineTotalInCents());
        self::assertSame(700, $lignes['Pipeau']->getLineTotalInCents());
        self::assertSame(1999 * 3 + 350 * 2, $commande->getTotalInCents(), 'Le total est la somme des lignes, en centimes.');
        self::assertSame($recap->totalEnCentimes, $commande->getTotalInCents());

        self::assertSame([], $this->panier()->lignes(), 'Le panier est vidé après la commande.');
        self::assertNull($this->session->get('panier'));
    }

    public function testLeSnapshotDesLignesEtLAdresseSurviventAuxChangementsDuProduit(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['priceInCents' => 2500, 'name' => 'Ocarina d\'origine']);
        $this->panier()->ajouter($produit->getId(), 2);
        $commande = $this->service()->passer($client, $this->donnees($this->service()->preparer()->empreinte));
        $idCommande = $commande->getId();
        $idProduit = $produit->getId();

        $em = $this->em();
        $em->clear();
        $produitModifie = $em->find(Product::class, $idProduit);
        $produitModifie->setName('Nom modifié')->setPriceInCents(9999);
        $em->flush();
        $em->clear();

        $recharge = $em->find(Order::class, $idCommande);
        self::assertInstanceOf(Order::class, $recharge);
        self::assertSame(OrderStatus::PendingPayment, $recharge->getStatus());
        self::assertCount(1, $recharge->getItems());
        /** @var OrderItem $ligne */
        $ligne = $recharge->getItems()->first();
        self::assertSame('Ocarina d\'origine', $ligne->getProductName(), 'Le nom est figé.');
        self::assertSame(2500, $ligne->getUnitPriceInCents(), 'Le prix est figé.');
        self::assertSame(5000, $recharge->getTotalInCents());

        // Hydratation de l'Embeddable depuis la base.
        $adresse = $recharge->getShippingAddress();
        self::assertSame('Ada Lovelace', $adresse->getRecipientName());
        self::assertSame('12 rue des Flûtes', $adresse->getLine1());
        self::assertNull($adresse->getLine2());
        self::assertSame('1000', $adresse->getPostalCode());
        self::assertSame('Bruxelles', $adresse->getCity());
        self::assertSame('BE', $adresse->getCountryCode());
    }

    public function testPanierVideRefuse(): void
    {
        $client = UserFactory::createOne();

        try {
            $this->service()->preparer();
            self::fail('Un panier vide doit lever PanierVideException.');
        } catch (PanierVideException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(PanierVideException::class);
        $this->service()->passer($client, $this->donnees('x'));
    }

    public function testPrixModifieApresLeRecapitulatif(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['priceInCents' => 1000]);
        $this->panier()->ajouter($produit->getId(), 1);
        $empreinte = $this->service()->preparer()->empreinte;

        // Nouvelle requête simulée : l'état mémoïsé du panier est réinitialisé comme le fait le noyau.
        $this->panier()->reset();
        $produit->setPriceInCents(1100);
        $this->em()->flush();

        try {
            $this->service()->passer($client, $this->donnees($empreinte));
            self::fail('Un prix modifié doit lever PanierModifieException.');
        } catch (PanierModifieException $exception) {
            self::assertNotEmpty($exception->getAvertissements());
            self::assertSame(1100, $exception->recapitulatif->totalEnCentimes, 'Le récapitulatif renvoyé reflète le nouveau prix.');
        }

        self::assertSame(0, $this->compter('customer_order'), 'Aucune commande ne doit être créée.');
        self::assertCount(1, $this->panier()->lignes(), 'Le panier reste intact.');
    }

    public function testEmpreinteInventeeRefusee(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne();
        $this->panier()->ajouter($produit->getId(), 1);

        $this->expectException(PanierModifieException::class);
        $this->service()->passer($client, $this->donnees('trop-courte'));
    }

    public function testStockDevenuInsuffisant(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Ocarina rare']);
        $this->panier()->ajouter($produit->getId(), 5);
        $empreinte = $this->service()->preparer()->empreinte;

        $this->panier()->reset(); // nouvelle requête simulée
        $produit->setStock(2);
        $this->em()->flush();

        try {
            $this->service()->passer($client, $this->donnees($empreinte));
            self::fail('Un stock insuffisant doit lever PanierModifieException.');
        } catch (PanierModifieException $exception) {
            self::assertStringContainsString('Ocarina rare', $exception->getAvertissements()[0]);
            self::assertSame(2, $exception->recapitulatif->lignes[0]->quantite);
        }
        self::assertSame(0, $this->compter('customer_order'));
    }

    public function testProduitDesactive(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne();
        $autre = ProductFactory::createOne();
        $this->panier()->ajouter($produit->getId(), 1);
        $this->panier()->ajouter($autre->getId(), 1);
        $empreinte = $this->service()->preparer()->empreinte;

        $this->panier()->reset(); // nouvelle requête simulée
        $produit->setActive(false);
        $this->em()->flush();

        try {
            $this->service()->passer($client, $this->donnees($empreinte));
            self::fail('Un produit désactivé doit lever PanierModifieException.');
        } catch (PanierModifieException $exception) {
            self::assertCount(1, $exception->getAvertissements());
            self::assertCount(1, $exception->recapitulatif->lignes, 'Le produit désactivé est retiré du récapitulatif.');
        }
        self::assertSame(0, $this->compter('customer_order'));
    }

    public function testAtomiciteEnCasDEchecPendantLaTransition(): void
    {
        $client = UserFactory::createOne();
        $produit = ProductFactory::createOne();
        $this->panier()->ajouter($produit->getId(), 2);
        $empreinte = $this->service()->preparer()->empreinte;
        $idProduit = $produit->getId()->toRfc4122();

        self::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.transition.checkout',
            static function (): never {
                throw new \RuntimeException('Échec simulé pendant la transition.');
            },
        );

        try {
            $this->service()->passer($client, $this->donnees($empreinte));
            self::fail('L\'exception de l\'écouteur doit remonter.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Échec simulé pendant la transition.', $exception->getMessage());
        }

        // L'EntityManager est fermé après l'échec : on repart d'un noyau neuf.
        self::ensureKernelShutdown();
        self::bootKernel();
        self::assertSame(0, $this->compter('customer_order'), 'Aucune commande ne doit subsister.');
        self::assertSame(0, $this->compter('order_item'), 'Aucune ligne ne doit subsister.');
        self::assertSame([$idProduit => 2], $this->session->get('panier'), 'Le panier de session reste intact.');
    }

    private function compter(string $table): int
    {
        return (int) self::getContainer()->get(Connection::class)->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table));
    }
}
