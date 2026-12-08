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

final class CartServiceTest extends TestCase
{
    /** @var array<string, Product> */
    private array $catalogue = [];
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
        $depot->method('trouverActifParId')->willReturnCallback(fn (string $id): ?Product => $this->catalogue[$id] ?? null);
        $depot->method('trouverActifsParIds')->willReturnCallback(
            fn (array $ids): array => array_values(array_filter(array_map(fn (string $id): ?Product => $this->catalogue[$id] ?? null, $ids))),
        );

        $this->panier = new CartService($pile, $depot);
    }

    private function produit(int $prix = 1000, int $stock = 5, bool $actif = true): Product
    {
        $p = (new Product())->setName('Ocarina')->setPriceInCents($prix)->setStock($stock)->setActive($actif);
        // Seuls les produits actifs sont renvoyés par le dépôt simulé, comme en base.
        if ($actif) {
            $this->catalogue[$p->getId()->toRfc4122()] = $p;
        }

        return $p;
    }

    public function testAjoutEtCumul(): void
    {
        $p = $this->produit();

        self::assertSame(ResultatAjoutPanier::Ajoute, $this->panier->ajouter($p->getId(), 2));
        self::assertSame(ResultatAjoutPanier::Ajoute, $this->panier->ajouter($p->getId()->toRfc4122()));

        self::assertSame(3, $this->panier->nombreArticles());
        self::assertSame([$p->getId()->toRfc4122() => 3], $this->session->get('panier'));
    }

    public function testPlafondDuStock(): void
    {
        $p = $this->produit(stock: 3);

        self::assertSame(ResultatAjoutPanier::Plafonne, $this->panier->ajouter($p->getId(), 8));
        self::assertSame(3, $this->panier->nombreArticles());
        self::assertSame(ResultatAjoutPanier::DejaAuMaximum, $this->panier->ajouter($p->getId()));
    }

    public function testPlafondGlobalDixParLigne(): void
    {
        $p = $this->produit(stock: 50);

        $this->panier->ajouter($p->getId(), 25);

        self::assertSame(10, $this->panier->nombreArticles());
    }

    public function testRuptureEtInactifRefuses(): void
    {
        $rupture = $this->produit(stock: 0);
        $inactif = $this->produit(actif: false);

        self::assertSame(ResultatAjoutPanier::Rupture, $this->panier->ajouter($rupture->getId()));
        self::assertSame(ResultatAjoutPanier::Indisponible, $this->panier->ajouter($inactif->getId()));
        self::assertSame(0, $this->panier->nombreArticles());
    }

    public function testUuidInvalideIgnore(): void
    {
        self::assertSame(ResultatAjoutPanier::Indisponible, $this->panier->ajouter('pas-un-uuid'));
        $this->panier->retirer('pas-un-uuid');
        $this->panier->modifierQuantite('pas-un-uuid', 3);

        self::assertSame([], $this->panier->lignes());
    }

    public function testSessionCorrompueIgnoree(): void
    {
        $this->session->set('panier', ['xxx' => 2, 'a' => 'b', 12 => 1]);

        self::assertSame([], $this->panier->lignes());
    }

    public function testProduitDevenuInactifPurge(): void
    {
        $p = $this->produit();
        $this->panier->ajouter($p->getId(), 2);
        unset($this->catalogue[$p->getId()->toRfc4122()]);

        self::assertSame([], $this->panier->lignes());
        self::assertCount(1, $this->panier->avertissements());
        self::assertNull($this->session->get('panier'));
    }

    public function testQuantiteRamenneeAuStock(): void
    {
        $p = $this->produit(stock: 5);
        $this->panier->ajouter($p->getId(), 5);
        $p->setStock(2);

        $lignes = $this->panier->lignes();

        self::assertSame(2, $lignes[0]->quantite);
        self::assertCount(1, $this->panier->avertissements());
    }

    public function testModifierQuantiteBorneeEtRetraitVidage(): void
    {
        $a = $this->produit(stock: 4);
        $b = $this->produit();
        $this->panier->ajouter($a->getId());
        $this->panier->ajouter($b->getId());

        $this->panier->modifierQuantite($a->getId(), 99);
        self::assertSame(4, $this->panier->lignes()[0]->quantite);
        $this->panier->modifierQuantite($a->getId(), 0);
        self::assertSame(1, $this->panier->lignes()[0]->quantite);

        $this->panier->retirer($a->getId());
        self::assertCount(1, $this->panier->lignes());

        $this->panier->vider();
        self::assertSame([], $this->panier->lignes());
    }

    public function testSousTotalEnCentimes(): void
    {
        $a = $this->produit(prix: 1999);
        $b = $this->produit(prix: 350);
        $this->panier->ajouter($a->getId(), 3);
        $this->panier->ajouter($b->getId(), 2);

        self::assertSame(1999 * 3 + 350 * 2, $this->panier->sousTotalEnCentimes());
        self::assertSame(5997, $this->panier->lignes()[0]->totalEnCentimes);
    }

    public function testQuantiteNulleOuNegativeRefusee(): void
    {
        $p = $this->produit();

        self::assertSame(ResultatAjoutPanier::Indisponible, $this->panier->ajouter($p->getId(), 0));
        self::assertSame(ResultatAjoutPanier::Indisponible, $this->panier->ajouter($p->getId(), -3));
        self::assertNull($this->session->get('panier'), 'Rien n\'est écrit en session.');
    }

    public function testDixUnitesSontAccepteesPuisLaLigneEstAuMaximum(): void
    {
        $p = $this->produit(stock: 20);

        self::assertSame(ResultatAjoutPanier::Ajoute, $this->panier->ajouter($p->getId(), CartService::QUANTITE_MAX_PAR_LIGNE));
        self::assertSame(ResultatAjoutPanier::DejaAuMaximum, $this->panier->ajouter($p->getId()));
        self::assertSame(10, $this->panier->nombreArticles());
    }

    public function testStockReduitAZeroRetireLaLigneAvecAvertissement(): void
    {
        $p = $this->produit(stock: 4);
        $this->panier->ajouter($p->getId(), 2);
        $p->setStock(0);

        self::assertSame([], $this->panier->lignes());
        self::assertCount(1, $this->panier->avertissements());
        self::assertStringContainsString('rupture', $this->panier->avertissements()[0]);
        self::assertNull($this->session->get('panier'));
    }

    public function testModifierQuantiteSurUnProduitDevenuEnRuptureRetireLaLigne(): void
    {
        $p = $this->produit(stock: 4);
        $this->panier->ajouter($p->getId(), 2);
        $p->setStock(0);

        $this->panier->modifierQuantite($p->getId(), 3);

        self::assertNull($this->session->get('panier'));
    }

    public function testModifierQuantiteIgnoreUneLigneAbsente(): void
    {
        $p = $this->produit();

        $this->panier->modifierQuantite($p->getId(), 3);

        self::assertNull($this->session->get('panier'), 'Modifier ne crée jamais de ligne.');
    }

    public function testUnProduitSupprimeNeBloquePasLesAutresLignes(): void
    {
        $garde = $this->produit(prix: 500);
        $supprime = $this->produit(prix: 700);
        $this->panier->ajouter($garde->getId(), 2);
        $this->panier->ajouter($supprime->getId(), 1);
        unset($this->catalogue[$supprime->getId()->toRfc4122()]);

        self::assertSame(1000, $this->panier->sousTotalEnCentimes());
        self::assertCount(1, $this->panier->lignes());
        self::assertSame([$garde->getId()->toRfc4122() => 2], $this->session->get('panier'));
    }

    public function testLePanierNeStockeQueDesEntiersParUuid(): void
    {
        $p = $this->produit(prix: 1999);
        $this->panier->ajouter($p->getId(), 2);

        foreach ($this->session->get('panier') as $cle => $quantite) {
            self::assertTrue(\Symfony\Component\Uid\Uuid::isValid($cle));
            self::assertIsInt($quantite);
        }
        self::assertIsInt($this->panier->sousTotalEnCentimes());
        self::assertIsInt($this->panier->lignes()[0]->totalEnCentimes);
    }

    public function testLePrixEstReluEnBaseAChaqueLecture(): void
    {
        $p = $this->produit(prix: 1000);
        $this->panier->ajouter($p->getId(), 2);
        $p->setPriceInCents(1250);

        self::assertSame(2500, $this->panier->sousTotalEnCentimes(), 'Aucun prix n\'est mémorisé en session.');
    }
}
