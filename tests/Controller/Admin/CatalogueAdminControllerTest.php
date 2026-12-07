<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueAdminControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function compter(string $table): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM '.$table);
    }

    private function stock(string $id): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT stock FROM product WHERE id = ?', [(\Symfony\Component\Uid\Uuid::fromString($id))->toBinary()]);
    }

    public function testTableauDeBord(): void
    {
        $client = $this->connecterAdmin();
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }

    public function testAjusterLeStockAjouteEtRetire(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '3']);
        self::assertResponseRedirects();
        self::assertSame(8, $this->stock($id));

        $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '-4']);
        self::assertSame(4, $this->stock($id));
    }

    public function testRetraitSuperieurAuStockEstRefuse(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 2]);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '-3']);

        self::assertSame(2, $this->stock($id));
    }

    public function testDeltaNulRefuse(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 2]);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->stock($id));
    }

    public function testProduitInconnuRepond404(): void
    {
        $client = $this->connecterAdmin();
        $client->request('GET', '/admin/product/0190a0a0-0000-7000-8000-000000000000/ajuster-stock');

        self::assertResponseStatusCodeSame(404);
    }

    public function testSuppressionDUnProduitJamaisCommande(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/admin/product');
        $this->supprimerParPost($client, 'product', $produit->getId()->toRfc4122(), 'App\\Controller\\Admin\\ProductCrudController');

        self::assertSame(0, $this->compter('product'));
    }

    public function testSuppressionDUnProduitCommandeEstRefusee(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5]);
        OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();

        $this->supprimerParPost($client, 'product', $produit->getId()->toRfc4122(), 'App\\Controller\\Admin\\ProductCrudController');

        self::assertSame(1, $this->compter('product'));
    }

    public function testSuppressionDUneCategorieNonVideEstRefusee(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie]);

        $this->supprimerParPost($client, 'category', $categorie->getId()->toRfc4122(), 'App\\Controller\\Admin\\CategoryCrudController');

        self::assertSame(1, $this->compter('category'));
    }

    public function testSuppressionDUneCategorieVide(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();

        $this->supprimerParPost($client, 'category', $categorie->getId()->toRfc4122(), 'App\\Controller\\Admin\\CategoryCrudController');

        self::assertSame(0, $this->compter('category'));
    }

    /** POST direct sur la route de suppression, avec le jeton EasyAdmin du contrôleur. */
    private function supprimerParPost(KernelBrowser $client, string $entite, string $id, string $controleur): void
    {
        $client->request('GET', '/admin');
        static::getContainer()->get('request_stack')->push($client->getRequest());
        $jeton = static::getContainer()->get('security.csrf.token_manager')->getToken('ea-delete-'.$controleur)->getValue();
        $client->getRequest()->getSession()->save();
        $client->request('POST', '/admin/'.$entite.'/'.$id.'/delete', ['token' => $jeton]);
    }
}
