<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Durcissement du back-office (audit de sécurité, étape 11) : échappement des flashs, remember-me, identifiants, rôles, slug. */
final class DurcissementAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function connexion(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testLeNomDUnProduitEstEchappeDansLeFlash(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['name' => '<script>alert(1)</script>', 'stock' => 5]);

        $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '2']);
        $client->followRedirect();

        $html = $client->getResponse()->getContent();
        self::assertStringContainsString('ajusté', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testUneConnexionParRememberMeSeuleNeDonnePasAccesAuBackOffice(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();

        $conteneur = static::getContainer();
        /** @var \Symfony\Component\Security\Core\Signature\SignatureHasher $hasher */
        $hasher = $conteneur->get('security.authenticator.remember_me_signature_hasher.main');
        $expiration = time() + 3600;
        $details = new RememberMeDetails($admin->getUserIdentifier(), $expiration, $hasher->computeSignatureHash($admin, $expiration));
        $client->getCookieJar()->set(new Cookie('REMEMBERME', $details->toString()));

        // Garde-fou du test : le cookie authentifie bien l'utilisateur sur une page ordinaire.
        $client->request('GET', '/compte/commandes');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');
    }

    public function testUnIdentifiantInvalideSurUneRouteNativeRepond404(): void
    {
        $client = $this->connecterAdmin();

        $client->request('GET', '/admin/product/pas-un-uuid');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/product/pas-un-uuid/edit');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnIdentifiantInvalideSurUneRoutePersonnaliseeRepond404(): void
    {
        $client = $this->connecterAdmin();

        $client->request('GET', '/admin/product/pas-un-uuid/ajuster-stock');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/order/pas-un-uuid/paiement-manuel');
        self::assertResponseStatusCodeSame(404);
    }

    public function testLeStockInitialAuDessusDeLaLimiteEstRefuse(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->selectButton('Créer')->form();
        $formulaire['Product[name]'] = 'Ocarina géant';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[description]'] = 'Test';
        $formulaire['Product[priceInCents]'] = '19,99';
        $formulaire['Product[stock]'] = '1000001';
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product WHERE name = ?', ['Ocarina géant']));
    }

    public function testUnSlugCalculeDejaPrisEstRefuseSansErreur500(): void
    {
        $client = $this->connecterAdmin();
        CategoryFactory::createOne(['name' => 'Autre nom', 'slug' => 'flute-basse']);

        $crawler = $client->request('GET', '/admin/category/new');
        $formulaire = $crawler->selectButton('Créer')->form();
        $formulaire['Category[name]'] = 'Flûte basse';
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM category WHERE name = ?', ['Flûte basse']));
    }

    public function testLesRolesInconnusSontConservesALEditionDUnUtilisateur(): void
    {
        $client = $this->connecterAdmin();
        $cible = UserFactory::createOne();
        $this->connexion()->executeStatement('UPDATE user SET roles = ? WHERE id = ?', [json_encode(['ROLE_SUPPORT']), $cible->getId()->toBinary()]);

        $crawler = $client->request('GET', '/admin/user/'.$cible->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['User']['roles'] = ['ROLE_ADMIN'];
        $client->request('POST', $formulaire->getUri(), $valeurs);

        $roles = json_decode((string) $this->connexion()->fetchOne('SELECT roles FROM user WHERE id = ?', [$cible->getId()->toBinary()]), true);
        self::assertContains('ROLE_ADMIN', $roles);
        self::assertContains('ROLE_SUPPORT', $roles);
    }
}
