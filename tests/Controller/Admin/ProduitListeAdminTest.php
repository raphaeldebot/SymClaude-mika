<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Admin\Filter\PrixEnEurosFilter;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 12 : liste des produits du back-office (badges, liens, filtres) et bascule actif/désactivé confirmée. */
final class ProduitListeAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecterAdmin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function actif(string $id): bool
    {
        return (bool) static::getContainer()->get(Connection::class)->fetchOne('SELECT is_active FROM product WHERE id = ?', [Uuid::fromString($id)->toBinary()]);
    }

    private function ligne(Crawler $page, string $id): Crawler
    {
        $ligne = $page->filter('tr[data-id="'.$id.'"]');
        self::assertCount(1, $ligne, 'La ligne du produit doit figurer dans la liste.');

        return $ligne;
    }

    /** @return iterable<string, array{int, string, string}> */
    public static function niveauxDeStock(): iterable
    {
        yield 'rupture' => [0, 'badge-stock--rupture', 'Rupture'];
        yield 'faible' => [2, 'badge-stock--faible', 'Stock faible : 2'];
        yield 'seuil inclus' => [3, 'badge-stock--faible', 'Stock faible : 3'];
        yield 'en stock' => [10, 'badge-stock--ok', 'En stock : 10'];
    }

    #[DataProvider('niveauxDeStock')]
    public function testBadgeDeStockAvecLibelleTexte(int $stock, string $classe, string $libelle): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => $stock]);

        $page = $client->request('GET', '/admin/product');

        self::assertResponseIsSuccessful();
        $badge = $this->ligne($page, $produit->getId()->toRfc4122())->filter('.badge-stock.'.$classe);
        self::assertCount(1, $badge);
        self::assertSame($libelle, trim($badge->text()), 'Le niveau doit être lisible sans la couleur.');
    }

    public function testBadgesActifLienPublicPrixEtCategorie(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina de test']);
        $actif = ProductFactory::createOne(['category' => $categorie, 'priceInCents' => 1999, 'imageFilename' => 'ocarina.png']);
        $inactif = ProductFactory::createOne(['category' => $categorie, 'active' => false]);

        $page = $client->request('GET', '/admin/product');

        self::assertResponseIsSuccessful();
        $ligneActif = $this->ligne($page, $actif->getId()->toRfc4122());
        self::assertCount(1, $ligneActif->filter('.badge-activite--actif'));
        self::assertStringContainsString('19,99', $ligneActif->text(), 'Le prix doit être affiché en euros.');
        self::assertSame('Ocarina de test', trim($ligneActif->filter('.badge-categorie')->text()));

        $lien = $ligneActif->filter('a[href="/produit/'.$actif->getId()->toRfc4122().'"]');
        self::assertCount(1, $lien, 'Un produit actif a un lien vers sa fiche publique.');
        self::assertSame('_blank', $lien->attr('target'));
        self::assertStringContainsString('noopener', (string) $lien->attr('rel'));

        $miniature = $ligneActif->filter('img.miniature-produit');
        self::assertCount(1, $miniature);
        self::assertStringContainsString('product_thumb', (string) $miniature->attr('src'), 'La liste utilise la miniature Liip, jamais l\'image brute.');

        $ligneInactif = $this->ligne($page, $inactif->getId()->toRfc4122());
        self::assertCount(1, $ligneInactif->filter('.badge-activite--inactif'));
        self::assertStringContainsString('Désactivé', $ligneInactif->text());
        self::assertCount(0, $ligneInactif->filter('a[href="/produit/'.$inactif->getId()->toRfc4122().'"]'), 'Pas de lien public pour un produit désactivé.');
    }

    public function testLeBasculementDActiviteDemandeUneConfirmation(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['active' => true]);
        $id = $produit->getId()->toRfc4122();

        // La liste ne contient ni interrupteur ni requête directe : seulement un lien vers la page de confirmation.
        $page = $client->request('GET', '/admin/product');
        self::assertCount(0, $this->ligne($page, $id)->filter('input[type="checkbox"]'));
        self::assertCount(1, $this->ligne($page, $id)->filter('a[href$="/activation/desactiver"]'));

        // GET : aucun effet.
        $client->request('GET', '/admin/product/'.$id.'/activation/desactiver');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->actif($id), 'Le GET de confirmation ne modifie rien.');

        // POST confirmé avec le jeton : désactivation, puis réactivation.
        $client->submitForm('Confirmer');
        self::assertResponseStatusCodeSame(303);
        self::assertFalse($this->actif($id));

        $client->request('GET', '/admin/product/'.$id.'/activation/activer');
        $client->submitForm('Confirmer');
        self::assertResponseStatusCodeSame(303);
        self::assertTrue($this->actif($id));
    }

    public function testLActivationEstJournaliseeAvecLAdministrateur(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->disableReboot(); // le même conteneur (donc le même journal) pour les deux requêtes
        $client->loginUser($admin);
        $produit = ProductFactory::createOne(['active' => true]);

        $handler = new \Monolog\Handler\TestHandler();
        $logger = static::getContainer()->get('monolog.logger.admin');
        self::assertInstanceOf(\Monolog\Logger::class, $logger);
        $logger->pushHandler($handler);

        $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/activation/desactiver');
        $client->submitForm('Confirmer');
        self::assertResponseStatusCodeSame(303);

        $enregistrements = array_values(array_filter($handler->getRecords(), static fn ($r): bool => str_contains((string) $r->message, 'Produit')));
        self::assertCount(1, $enregistrements);
        self::assertSame($admin->getId()->toRfc4122(), $enregistrements[0]->context['administrateur']);
        self::assertSame($produit->getId()->toRfc4122(), $enregistrements[0]->context['produit']);
    }

    public function testBasculementAvecJetonCsrfInvalideNeModifieRien(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['active' => true]);
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/product/'.$id.'/activation/desactiver');
        $formulaire = $crawler->selectButton('Confirmer')->form();
        $formulaire['confirmation[_token]'] = 'jeton-invalide';
        $client->submit($formulaire);

        self::assertTrue($this->actif($id), 'Un jeton CSRF invalide ne doit rien modifier.');
    }

    public function testBasculementReserveAuxAdministrateurs(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['active' => true]);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', '/admin/product/'.$id.'/activation/desactiver');
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/product/'.$id.'/activation/desactiver', ['confirmation' => ['confirmer' => '']]);
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->actif($id));
    }

    public function testEtatInconnuRepond404(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/activation/supprimer');

        self::assertResponseStatusCodeSame(404);
    }

    public function testFiltreParNiveauDeStock(): void
    {
        $client = $this->connecterAdmin();
        $rupture = ProductFactory::createOne(['stock' => 0]);
        $faible = ProductFactory::createOne(['stock' => 3]);
        $stocke = ProductFactory::createOne(['stock' => 4]);

        foreach (['rupture' => $rupture, 'faible' => $faible, 'disponible' => $stocke] as $niveau => $attendu) {
            $page = $client->request('GET', '/admin/product', ['filters' => ['stock' => ['comparison' => '=', 'value' => $niveau]]]);
            self::assertResponseIsSuccessful();
            self::assertCount(1, $page->filter('tbody tr[data-id]'), 'Niveau '.$niveau.' : un seul produit attendu.');
            $this->ligne($page, $attendu->getId()->toRfc4122());
        }
    }

    public function testFiltreParActifEtCategorie(): void
    {
        $client = $this->connecterAdmin();
        $categorieA = CategoryFactory::createOne();
        $categorieB = CategoryFactory::createOne();
        $actifA = ProductFactory::createOne(['category' => $categorieA]);
        $inactifA = ProductFactory::createOne(['category' => $categorieA, 'active' => false]);
        ProductFactory::createOne(['category' => $categorieB]);

        $page = $client->request('GET', '/admin/product', ['filters' => [
            'category' => ['comparison' => '=', 'value' => $categorieA->getId()->toRfc4122()],
            'active' => '0',
        ]]);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('tbody tr[data-id]'));
        $this->ligne($page, $inactifA->getId()->toRfc4122());
        self::assertCount(0, $page->filter('tr[data-id="'.$actifA->getId()->toRfc4122().'"]'));
    }

    public function testFiltreParPrixSaisiEnEuros(): void
    {
        $client = $this->connecterAdmin();
        $moinsCher = ProductFactory::createOne(['priceInCents' => 1999]);
        $plusCher = ProductFactory::createOne(['priceInCents' => 2050]);

        $page = $client->request('GET', '/admin/product', ['filters' => ['priceInCents' => ['comparison' => '>=', 'value' => '20,50']]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('tbody tr[data-id]'));
        $this->ligne($page, $plusCher->getId()->toRfc4122());

        $page = $client->request('GET', '/admin/product', ['filters' => ['priceInCents' => ['comparison' => '=', 'value' => '19,99']]]);
        self::assertCount(1, $page->filter('tbody tr[data-id]'), 'La saisie « 19,99 » doit correspondre à 1999 centimes exactement.');
        $this->ligne($page, $moinsCher->getId()->toRfc4122());
    }

    /** @return iterable<string, array{string, int|null}> */
    public static function saisiesDePrix(): iterable
    {
        yield 'virgule' => ['19,99', 1999];
        yield 'point' => ['19.99', 1999];
        yield 'entier' => ['20', 2000];
        yield 'une décimale' => ['0,5', 50];
        yield 'surplus tronqué' => ['1,239', 123];
        yield 'texte' => ['abc', null];
        yield 'négatif' => ['-1', null];
    }

    #[DataProvider('saisiesDePrix')]
    public function testConversionEurosEnCentimesParLectureDeChaine(string $saisie, ?int $attendu): void
    {
        self::assertSame($attendu, PrixEnEurosFilter::enCentimes($saisie));
    }

    public function testRechercheParNomEtDescription(): void
    {
        $client = $this->connecterAdmin();
        $parNom = ProductFactory::createOne(['name' => 'Pipeau Zéphyr', 'description' => 'Bois clair.']);
        $parDescription = ProductFactory::createOne(['name' => 'Autre flûte', 'description' => 'Souffle zéphyr léger.']);
        ProductFactory::createOne(['name' => 'Ocarina', 'description' => 'Céramique.']);

        $page = $client->request('GET', '/admin/product', ['query' => 'zéphyr']);

        self::assertResponseIsSuccessful();
        self::assertCount(2, $page->filter('tbody tr[data-id]'));
        $this->ligne($page, $parNom->getId()->toRfc4122());
        $this->ligne($page, $parDescription->getId()->toRfc4122());
    }
}
