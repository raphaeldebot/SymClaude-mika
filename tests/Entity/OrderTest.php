<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\PostalAddress;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private function creerUtilisateur(): User
    {
        return (new User())->setEmail('Client@Example.COM')->setFirstName('Ada')->setLastName('Lovelace');
    }

    private function creerAdresse(): PostalAddress
    {
        return new PostalAddress('Ada Lovelace', '1 rue des Flûtes', null, '1000', 'Bruxelles', 'BE');
    }

    private function creerProduit(string $nom, int $prix, ?string $image = null): Product
    {
        return (new Product())
            ->setCategory((new Category())->setName('Ocarina'))
            ->setName($nom)
            ->setDescription('Description')
            ->setPriceInCents($prix)
            ->setStock(10)
            ->setImageFilename($image);
    }

    public function testNouvelleCommandeEstUnPanierVide(): void
    {
        $commande = new Order($this->creerUtilisateur(), $this->creerAdresse());

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertSame(0, $commande->getTotalInCents());
        self::assertSame('client@example.com', $commande->getCustomerEmail());
    }

    public function testAdresseDeLivraisonFixeeDansLeConstructeur(): void
    {
        $adresse = $this->creerAdresse();
        $commande = new Order($this->creerUtilisateur(), $adresse);

        self::assertSame($adresse, $commande->getShippingAddress());
        self::assertSame('Bruxelles', $commande->getShippingAddress()->getCity());
        // Aucun mutateur : l'adresse est un snapshot.
        self::assertFalse(method_exists($commande, 'setShippingAddress'), "L'adresse d'une commande ne doit pas être modifiable.");
    }

    public function testAddItemCopieLeSnapshotEtRecalculeLeTotal(): void
    {
        $commande = new Order($this->creerUtilisateur(), $this->creerAdresse());
        $ocarina = $this->creerProduit('Ocarina alto', 2599, 'alto.jpg');
        $ligne = $commande->addItem($ocarina, 2);
        $commande->addItem($this->creerProduit('Ocarina soprano', 1500), 1);

        self::assertSame('Ocarina alto', $ligne->getProductName());
        self::assertSame('alto.jpg', $ligne->getProductImage());
        self::assertSame(2599, $ligne->getUnitPriceInCents());
        self::assertSame(5198, $ligne->getLineTotalInCents());
        self::assertSame(6698, $commande->getTotalInCents());

        // Le snapshot ne suit pas les modifications ultérieures du produit.
        $ocarina->setName('Renommé')->setPriceInCents(9999);
        self::assertSame('Ocarina alto', $ligne->getProductName());
        self::assertSame(2599, $ligne->getUnitPriceInCents());
    }

    public function testAddItemRefuseUneQuantiteInvalide(): void
    {
        $this->expectException(\LogicException::class);
        (new Order($this->creerUtilisateur(), $this->creerAdresse()))->addItem($this->creerProduit('A', 100), 0);
    }

    public function testAddItemRefuseUnProduitDejaPresent(): void
    {
        $commande = new Order($this->creerUtilisateur(), $this->creerAdresse());
        $produit = $this->creerProduit('A', 100);
        $commande->addItem($produit, 1);

        $this->expectException(\LogicException::class);
        $commande->addItem($produit, 1);
    }


    public function testEnregistrerUnPaiementExigeUneCommandeEnAttente(): void
    {
        $commande = new Order($this->creerUtilisateur(), $this->creerAdresse());

        $this->expectException(\LogicException::class);
        $commande->recordPayment('FAKE-abc');
    }

    // Le refus d'ajout sur une commande sortie du panier est testé dans
    // OrderProcessWorkflowTest : le statut ne change que par le workflow (ADR 0002).
}
