<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contrôle d'accès du back-office : anonyme → /connexion, ROLE_USER → 403, administrateur → 200, inconnu → 404. */
final class AccesAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const ID_INCONNU = '0190a0a0-0000-7000-8000-000000000000';

    /** @return iterable<string, array{string}> */
    public static function pagesDeListe(): iterable
    {
        yield 'tableau de bord' => ['/admin'];
        yield 'produits' => ['/admin/product'];
        yield 'catégories' => ['/admin/category'];
        yield 'commandes' => ['/admin/order'];
        yield 'utilisateurs' => ['/admin/user'];
    }

    #[DataProvider('pagesDeListe')]
    public function testAnonymeEstRedirigeVersLaConnexion(string $url): void
    {
        $client = static::createClient();

        $client->request('GET', $url);

        self::assertResponseRedirects('/connexion');
    }

    #[DataProvider('pagesDeListe')]
    public function testUnSimpleUtilisateurRecoit403(string $url): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pagesDeListe')]
    public function testUnAdministrateurAccedeAuxListes(string $url): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public function testUnAdministrateurAccedeAuxFiches(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::Paid)->create();

        foreach ([
            '/admin/product/'.$produit->getId()->toRfc4122(),
            '/admin/category/'.$produit->getCategory()->getId()->toRfc4122(),
            '/admin/order/'.$commande->getId()->toRfc4122(),
            '/admin/user/'.$admin->getId()->toRfc4122(),
        ] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful(sprintf('La fiche %s doit répondre 200.', $url));
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function urlsAvecIdentifiantInconnu(): iterable
    {
        yield 'fiche produit' => ['GET', '/admin/product/%s'];
        yield 'édition produit' => ['GET', '/admin/product/%s/edit'];
        yield 'ajustement de stock' => ['GET', '/admin/product/%s/ajuster-stock'];
        yield 'fiche catégorie' => ['GET', '/admin/category/%s'];
        yield 'édition catégorie' => ['GET', '/admin/category/%s/edit'];
        yield 'fiche commande' => ['GET', '/admin/order/%s'];
        yield 'transition ship' => ['GET', '/admin/order/%s/transition/ship'];
        yield 'transition cancel' => ['GET', '/admin/order/%s/transition/cancel'];
        yield 'transition refund' => ['GET', '/admin/order/%s/transition/refund'];
        yield 'paiement manuel' => ['GET', '/admin/order/%s/paiement-manuel'];
        yield 'fiche utilisateur' => ['GET', '/admin/user/%s'];
        yield 'édition utilisateur' => ['GET', '/admin/user/%s/edit'];
    }

    #[DataProvider('urlsAvecIdentifiantInconnu')]
    public function testIdentifiantInconnuRepond404(string $methode, string $modele): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request($methode, sprintf($modele, self::ID_INCONNU));

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function actionsAvecIdentifiant(): iterable
    {
        yield 'ajustement de stock' => ['/admin/product/%s/ajuster-stock'];
        yield 'transition ship' => ['/admin/order/%s/transition/ship'];
        yield 'paiement manuel' => ['/admin/order/%s/paiement-manuel'];
    }

    #[DataProvider('actionsAvecIdentifiant')]
    public function testLesActionsPersonnaliseesRefusentAnonymesEtSimplesUtilisateurs(string $modele): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]], OrderStatus::PendingPayment)->create();
        $id = str_contains($modele, '/product/') ? $produit->getId()->toRfc4122() : $commande->getId()->toRfc4122();

        $client->request('POST', sprintf($modele, $id));
        self::assertResponseRedirects('/connexion');

        $client->loginUser(UserFactory::createOne());
        $client->request('POST', sprintf($modele, $id));
        self::assertResponseStatusCodeSame(403);
    }

    public function testLaPageChargeLEntreeAdminPourLeCsrf(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('csrf_protection_controller', $client->getResponse()->getContent(), 'L\'importmap doit charger le contrôleur CSRF.');
    }

    public function testAucunLienGetVersLaDeconnexion(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/admin');

        self::assertSelectorNotExists('a[href*="deconnexion"]');
    }

    public function testLeLienAdministrationApparaitPourUnAdministrateurSeulement(): void
    {
        $client = static::createClient();
        CategoryFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/catalogue');
        self::assertSelectorNotExists('a[href="/admin"]');

        $client->loginUser(UserFactory::new()->admin()->create());
        $client->request('GET', '/catalogue');
        self::assertSelectorExists('a[href="/admin"]');
    }
}
