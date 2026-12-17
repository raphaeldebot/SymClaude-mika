<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 12 : liste des catégories du back-office (décomptes, liens, suppression protégée). */
final class CategorieListeAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    public function testDecomptesTotalEtActifsEtLiens(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne(['name' => 'Flûtes de test', 'slug' => 'flutes-de-test', 'description' => 'Une description visible.']);
        ProductFactory::createOne(['category' => $categorie]);
        ProductFactory::createOne(['category' => $categorie]);
        ProductFactory::createOne(['category' => $categorie, 'active' => false]);
        $vide = CategoryFactory::createOne(['name' => 'Catégorie vide']);

        $page = $client->request('GET', '/admin/category');

        self::assertResponseIsSuccessful();
        $ligne = $page->filter('tr[data-id="'.$categorie->getId()->toRfc4122().'"]');
        self::assertCount(1, $ligne);
        self::assertSame('3', trim($ligne->filter('td[data-column="products"]')->text()), 'Total des produits.');
        self::assertSame('2', trim($ligne->filter('td[data-column="slug"]')->text()), 'Produits actifs seulement.');
        self::assertStringContainsString('Une description visible.', $ligne->text());

        $collection = $ligne->filter('a[href="/catalogue/categorie/flutes-de-test"]');
        self::assertCount(1, $collection, 'Lien vers le catalogue public de la catégorie.');
        self::assertSame('_blank', $collection->attr('target'));
        self::assertStringContainsString('noopener', (string) $collection->attr('rel'));

        $ligneVide = $page->filter('tr[data-id="'.$vide->getId()->toRfc4122().'"]');
        self::assertSame('0', trim($ligneVide->filter('td[data-column="products"]')->text()));
        self::assertSame('0', trim($ligneVide->filter('td[data-column="slug"]')->text()));
    }

    public function testLeLienVersLesProduitsFiltreSurLaCategorie(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();
        $autre = CategoryFactory::createOne();
        $dedans = ProductFactory::createOne(['category' => $categorie]);
        $dehors = ProductFactory::createOne(['category' => $autre]);

        $page = $client->request('GET', '/admin/category');
        $lien = $page->filter('tr[data-id="'.$categorie->getId()->toRfc4122().'"] a[href*="filters"]');
        self::assertCount(1, $lien, 'Lien rapide vers la liste des produits filtrée.');

        $liste = $client->request('GET', (string) $lien->attr('href'));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $liste->filter('tr[data-id="'.$dedans->getId()->toRfc4122().'"]'));
        self::assertCount(0, $liste->filter('tr[data-id="'.$dehors->getId()->toRfc4122().'"]'));
    }

    public function testSuppressionMasqueePourUneCategorieNonVideEtRefuseeCoteServeur(): void
    {
        $client = $this->connecterAdmin();
        $pleine = CategoryFactory::createOne();
        $videCategorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $pleine]);

        $page = $client->request('GET', '/admin/category');

        self::assertCount(0, $page->filter('tr[data-id="'.$pleine->getId()->toRfc4122().'"] .action-delete'));
        self::assertCount(1, $page->filter('tr[data-id="'.$videCategorie->getId()->toRfc4122().'"] .action-delete'));
        // Le refus serveur (POST direct) est couvert par CatalogueAdminControllerTest.
        self::assertSame(2, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM category'));
    }

    public function testAccesInterditAuClient(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/category');

        self::assertResponseStatusCodeSame(403);
    }
}
