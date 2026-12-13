<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Enum\ResultatAjoutPanier;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** Mémoïsation de lignes(), avertissements persistants et produit déjà chargé. */
final class CartServiceMemoisationTest extends TestCase
{
    /** @var array<string, Product> */
    private array $catalogue = [];
    private int $selectLignes = 0;
    private int $selectUnitaires = 0;
    private Session $session;
    private CartService $panier;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $pile = new RequestStack();
        $pile->push($requete);

        $depot = $this->createStub(ProductRepository::class);
        $depot->method('trouverActifParId')->willReturnCallback(function (string $id): ?Product {
            ++$this->selectUnitaires;

            return $this->catalogue[$id] ?? null;
        });
        $depot->method('trouverActifsParIds')->willReturnCallback(function (array $ids): array {
            ++$this->selectLignes;

            return array_values(array_filter(array_map(fn (string $id): ?Product => $this->catalogue[$id] ?? null, $ids)));
        });

        $this->panier = new CartService($pile, $depot);
    }

    private function produit(int $stock = 5, bool $actif = true, string $nom = 'Ocarina'): Product
    {
        $p = (new Product())->setName($nom)->setPriceInCents(1000)->setStock($stock)->setActive($actif);
        if ($actif) {
            $this->catalogue[$p->getId()->toRfc4122()] = $p;
        }

        return $p;
    }

    public function testLignesEstMemoiseeUnSeulSelectPourPlusieursAppels(): void
    {
        $p = $this->produit();
        $this->panier->ajouter($p->getId(), 2);
        $this->selectLignes = 0;

        $this->panier->lignes();
        $this->panier->lignes();
        $this->panier->nombreArticles();
        $this->panier->sousTotalEnCentimes();
        $this->panier->avertissements();

        self::assertSame(1, $this->selectLignes, 'Un seul SELECT groupé doit servir tous les appels.');
    }

    public function testPanierVideNeInterrogeJamaisLaBase(): void
    {
        $this->panier->lignes();
        $this->panier->nombreArticles();

        self::assertSame(0, $this->selectLignes);
    }

    public function testInvalidationApresAjouterModifierRetirerEtVider(): void
    {
        $p = $this->produit(stock: 10);
        $this->panier->ajouter($p->getId(), 1);
        self::assertSame(1, $this->panier->nombreArticles());

        $this->panier->ajouter($p->getId(), 2);
        self::assertSame(3, $this->panier->nombreArticles(), 'ajouter() doit invalider la mémoïsation.');
        self::assertSame(3000, $this->panier->sousTotalEnCentimes());

        $this->panier->modifierQuantite($p->getId(), 7);
        self::assertSame(7, $this->panier->nombreArticles(), 'modifierQuantite() doit invalider la mémoïsation.');

        $this->panier->retirer($p->getId());
        self::assertSame(0, $this->panier->nombreArticles(), 'retirer() doit invalider la mémoïsation.');

        $this->panier->ajouter($p->getId(), 2);
        self::assertSame(2, $this->panier->nombreArticles());
        $this->panier->vider();
        self::assertSame(0, $this->panier->nombreArticles(), 'vider() doit invalider la mémoïsation.');
        self::assertSame([], $this->panier->lignes());
    }

    public function testAvertissementsRestentVisiblesTantQuIlsNeSontPasConsommes(): void
    {
        $p = $this->produit(stock: 5, nom: 'Pipeau rare');
        $this->panier->ajouter($p->getId(), 5);
        $p->setStock(2); // le stock baisse après l'ajout

        // Le compteur de l'en-tête évalue le panier en premier.
        self::assertSame(2, $this->panier->nombreArticles());

        $attendu = ['La quantité de « Pipeau rare » a été ramenée à 2 (stock disponible).'];
        self::assertSame($attendu, $this->panier->avertissements(), 'avertissements() ne doit pas effacer.');
        self::assertSame($attendu, $this->panier->avertissements());
        self::assertSame($attendu, $this->panier->consommerAvertissements());
        self::assertSame([], $this->panier->avertissements(), 'Après consommation, plus rien.');
        self::assertSame([], $this->panier->consommerAvertissements());
    }

    public function testAvertissementSurvitAUneNouvelleInstanceDeService(): void
    {
        $p = $this->produit(stock: 5);
        $this->panier->ajouter($p->getId(), 5);
        $p->setStock(0);
        $this->panier->nombreArticles(); // purge + avertissement en session

        $reste = $this->session->get('panier_avertissements');
        self::assertIsArray($reste);
        self::assertCount(1, $reste, 'L\'avertissement doit être conservé en session.');
    }

    public function testViderEffaceAussiLesAvertissements(): void
    {
        $p = $this->produit(stock: 5);
        $this->panier->ajouter($p->getId(), 5);
        $p->setStock(0);
        $this->panier->nombreArticles();

        $this->panier->vider();

        self::assertSame([], $this->panier->avertissements());
    }

    public function testProduitChargeValideEvitelaRequete(): void
    {
        $p = $this->produit();

        $resultat = $this->panier->ajouter($p->getId(), 1, $p);

        self::assertSame(ResultatAjoutPanier::Ajoute, $resultat);
        self::assertSame(0, $this->selectUnitaires, 'Le produit fourni doit être utilisé sans relire la base.');
    }

    public function testProduitChargeInactifRetombeSurLaBase(): void
    {
        $inactif = $this->produit(actif: false);

        $resultat = $this->panier->ajouter($inactif->getId(), 1, $inactif);

        self::assertSame(ResultatAjoutPanier::Indisponible, $resultat, 'Un produit inactif fourni ne doit jamais être ajouté.');
        self::assertSame(1, $this->selectUnitaires, 'La base doit faire foi.');
        self::assertSame(0, $this->panier->nombreArticles());
    }

    public function testProduitChargeDUnAutreIdentifiantRetombeSurLaBase(): void
    {
        $voulu = $this->produit(nom: 'Voulu');
        $autre = $this->produit(nom: 'Autre');

        $this->panier->ajouter($voulu->getId(), 1, $autre);

        self::assertSame(1, $this->selectUnitaires);
        $lignes = $this->panier->lignes();
        self::assertCount(1, $lignes);
        self::assertSame('Voulu', $lignes[0]->produit->getName(), 'C\'est le produit de l\'identifiant demandé qui doit être ajouté.');
    }

    public function testResetVideLesLignesMemoisees(): void
    {
        self::assertInstanceOf(\Symfony\Contracts\Service\ResetInterface::class, $this->panier);
        $p = $this->produit();
        $this->panier->ajouter($p->getId(), 1, $p);
        $this->panier->lignes();
        $this->panier->lignes();
        self::assertSame(1, $this->selectLignes);

        $this->panier->reset();
        $this->panier->lignes();

        self::assertSame(2, $this->selectLignes, 'Après reset(), les lignes sont relues en base.');
    }

    public function testPlafondsDeStockEtDeQuantiteAvecProduitCharge(): void
    {
        $p = $this->produit(stock: 3);
        self::assertSame(ResultatAjoutPanier::Plafonne, $this->panier->ajouter($p->getId(), 8, $p));
        self::assertSame(3, $this->panier->nombreArticles());
        self::assertSame(ResultatAjoutPanier::DejaAuMaximum, $this->panier->ajouter($p->getId(), 1, $p));

        $gros = $this->produit(stock: 50);
        $this->panier->ajouter($gros->getId(), 25, $gros);
        self::assertSame(3 + CartService::QUANTITE_MAX_PAR_LIGNE, $this->panier->nombreArticles());

        $vide = $this->produit(stock: 0);
        self::assertSame(ResultatAjoutPanier::Rupture, $this->panier->ajouter($vide->getId(), 1, $vide));
    }
}
