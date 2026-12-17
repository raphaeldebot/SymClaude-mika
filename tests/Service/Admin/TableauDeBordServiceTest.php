<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Admin\TableauDeBordService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Définitions du tableau de bord (ADR 0007, § 7) sur des jeux de données maîtrisés. */
final class TableauDeBordServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): TableauDeBordService
    {
        return static::getContainer()->get(TableauDeBordService::class);
    }

    public function testEtatVide(): void
    {
        $tdb = $this->service()->calculer();

        self::assertSame(0, $tdb->produitsTotal);
        self::assertSame(0, $tdb->produitsActifs);
        self::assertSame(0, $tdb->ruptures);
        self::assertSame(0, $tdb->stockFaible);
        self::assertSame(0, $tdb->clients);
        self::assertSame(0, $tdb->commandesTotal);
        self::assertSame(0, $tdb->ventesEnCentimes);
        self::assertSame(0, $tdb->rembourseEnCentimes);
        self::assertSame([], $tdb->dernieresCommandes);
        self::assertSame([], $tdb->aReapprovisionner);
        self::assertSame([], $tdb->produitsParCategorie);
        self::assertCount(\count(OrderStatus::cases()), $tdb->parStatut, 'Chaque statut figure, zéros inclus.');
        self::assertCount(TableauDeBordService::JOURS_EVOLUTION, $tdb->ventesParJour, 'Les jours sans vente sont complétés à zéro.');
        self::assertSame(0, $tdb->ventesDeLaPeriode());
        self::assertTrue($tdb->graphiqueVentes->estVide());
        self::assertTrue($tdb->graphiqueStatuts->estVide());
        self::assertTrue($tdb->graphiqueCategories->estVide());
    }

    public function testVentesSimuleesSontLesCommandesPayeesEtExpedieesEnCentimes(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 50]);
        OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();      // 1999
        OrderFactory::new()->avecLignes([[$produit, 3]], OrderStatus::Shipped)->create();   // 5997
        OrderFactory::new()->avecLignes([[$produit, 2]], OrderStatus::Refunded)->create();  // 3998, à part
        OrderFactory::new()->avecLignes([[$produit, 4]], OrderStatus::Cancelled)->create();
        OrderFactory::new()->avecLignes([[$produit, 5]], OrderStatus::PendingPayment)->create();
        OrderFactory::new()->avecLignes([[$produit, 6]], OrderStatus::Cart)->create();

        $tdb = $this->service()->calculer();

        self::assertSame(1999 + 5997, $tdb->ventesEnCentimes);
        self::assertSame(1, $tdb->commandesPayees);
        self::assertSame(1, $tdb->commandesExpediees);
        self::assertSame(2, $tdb->commandesVendues());
        self::assertSame(1, $tdb->commandesRemboursees);
        self::assertSame(3998, $tdb->rembourseEnCentimes, 'Les remboursées sont comptées à part, jamais dans les ventes.');
        self::assertSame(1, $tdb->commandesEnAttente);
        self::assertSame(6, $tdb->commandesTotal);
        self::assertIsInt($tdb->ventesEnCentimes);

        // Évolution : tout est daté d'aujourd'hui, dernier jour de la période.
        self::assertSame(1999 + 5997, $tdb->ventesDeLaPeriode());
        $dernier = $tdb->ventesParJour[TableauDeBordService::JOURS_EVOLUTION - 1];
        self::assertSame(1999 + 5997, $dernier->montantEnCentimes);
        self::assertSame(2, $dernier->commandes);
        self::assertFalse($tdb->graphiqueVentes->estVide());

        $parStatut = [];
        foreach ($tdb->parStatut as $ligne) {
            $parStatut[$ligne->statut->value] = $ligne->nombre;
        }
        self::assertSame(['cart' => 1, 'pending_payment' => 1, 'paid' => 1, 'shipped' => 1, 'cancelled' => 1, 'refunded' => 1], $parStatut);
    }

    public function testRupturesNeCompteQueLesProduitsActifs(): void
    {
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => false]);
        ProductFactory::createOne(['stock' => 5, 'active' => true]);

        $tdb = $this->service()->calculer();

        self::assertSame(2, $tdb->ruptures);
        self::assertSame(4, $tdb->produitsTotal);
        self::assertSame(3, $tdb->produitsActifs);
    }

    public function testStockFaibleExclutLesRupturesLesInactifsEtLesStocksSuperieursAuSeuil(): void
    {
        ProductFactory::createOne(['stock' => 1, 'active' => true]);
        ProductFactory::createOne(['stock' => TableauDeBordService::SEUIL_STOCK_FAIBLE, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => TableauDeBordService::SEUIL_STOCK_FAIBLE + 1, 'active' => true]);
        ProductFactory::createOne(['stock' => 2, 'active' => false]);

        $tdb = $this->service()->calculer();

        self::assertSame(2, $tdb->stockFaible);
        self::assertSame(1, $tdb->ruptures);
        self::assertSame(TableauDeBordService::SEUIL_STOCK_FAIBLE, $tdb->seuilStockFaible);
    }

    public function testProduitsAReapprovisionnerSontTriesRupturesD_abord(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina de test']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'B stock deux', 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'A rupture', 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Inactif', 'stock' => 0, 'active' => false]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Confortable', 'stock' => 9]);

        $liste = $this->service()->calculer()->aReapprovisionner;

        self::assertCount(2, $liste);
        self::assertSame('A rupture', $liste[0]->nom);
        self::assertSame(0, $liste[0]->stock);
        self::assertSame('B stock deux', $liste[1]->nom);
        self::assertSame('Ocarina de test', $liste[1]->categorie);
    }

    public function testClientsExclutLesAdministrateurs(): void
    {
        UserFactory::createMany(2);
        UserFactory::new()->admin()->create();

        self::assertSame(2, $this->service()->calculer()->clients);
    }

    public function testProduitsActifsParCategorie(): void
    {
        $a = CategoryFactory::createOne(['name' => 'Cat A']);
        $b = CategoryFactory::createOne(['name' => 'Cat B']);
        ProductFactory::createMany(3, ['category' => $a]);
        ProductFactory::createOne(['category' => $b]);
        ProductFactory::createOne(['category' => $b, 'active' => false]);

        $liste = $this->service()->calculer()->produitsParCategorie;

        self::assertCount(2, $liste);
        self::assertSame('Cat A', $liste[0]->categorie);
        self::assertSame(3, $liste[0]->produits);
        self::assertSame('Cat B', $liste[1]->categorie);
        self::assertSame(1, $liste[1]->produits, 'Les produits inactifs ne sont pas comptés.');
    }

    public function testDernieresCommandesLimiteesAvecStatutEtTotal(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 1000, 'stock' => 99]);
        foreach (range(1, 7) as $quantite) {
            OrderFactory::new()->avecLignes([[$produit, $quantite]], OrderStatus::PendingPayment)->create();
        }

        $liste = $this->service()->calculer()->dernieresCommandes;

        self::assertCount(TableauDeBordService::NOMBRE_DERNIERES_COMMANDES, $liste);
        self::assertSame(OrderStatus::PendingPayment, $liste[0]->statut);
        self::assertSame(0, $liste[0]->totalEnCentimes % 1000);
        self::assertSame(8, \strlen($liste[0]->reference()));
    }
}
