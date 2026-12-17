<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProduitAdminControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** PNG 1x1 valide. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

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

    /** @return array<string, mixed>|false */
    private function ligneProduit(string $id): array|false
    {
        return $this->connexion()->fetchAssociative('SELECT * FROM product WHERE id = ?', [Uuid::fromString($id)->toBinary()]);
    }

    private function fichierPng(string $nom = 'flute.png'): UploadedFile
    {
        $chemin = sys_get_temp_dir().'/'.uniqid('png', true).'.png';
        file_put_contents($chemin, base64_decode(self::PNG, true));

        return new UploadedFile($chemin, $nom, 'image/png', null, true);
    }

    public function testEditionDuNomNEcrasePasLeStockDecrementeEnConcurrence(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 10, 'name' => 'Nom initial']);
        $id = $produit->getId()->toRfc4122();

        // L'administrateur ouvre le formulaire d'édition (stock lu : 10)...
        $crawler = $client->request('GET', '/admin/product/'.$id.'/edit');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();

        // ... pendant ce temps, une vente décrémente le stock par DBAL (comme CommandePayeeSubscriber).
        $this->connexion()->executeStatement('UPDATE product SET stock = stock - 4 WHERE id = ?', [$produit->getId()->toBinary()]);

        $formulaire['Product[name]'] = 'Nom modifié';
        $client->submit($formulaire);

        $ligne = $this->ligneProduit($id);
        self::assertSame('Nom modifié', $ligne['name'], 'Le nom doit être modifié.');
        self::assertSame(6, (int) $ligne['stock'], 'Le stock de la vente concurrente ne doit pas être écrasé par l\'édition.');
    }

    public function testLeFormulaireDEditionNeContientPasDeChampStock(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="Product[stock]"]', 'Le stock ne doit pas être éditable en modification.');
    }

    public function testCreationAvecImageEtPrixSaisiEnEuros(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->selectButton('Créer')->form();
        $formulaire['Product[name]'] = 'Ocarina de test';
        $formulaire['Product[category]'] = (string) $categorie->getId()->toRfc4122();
        $formulaire['Product[description]'] = 'Description de test.';
        $formulaire['Product[priceInCents]'] = '19,99';
        $formulaire['Product[stock]'] = '7';
        $formulaire['Product[imageFile][file]']->upload($this->fichierPng()->getPathname());
        $client->submit($formulaire);

        $ligne = $this->connexion()->fetchAssociative('SELECT * FROM product WHERE name = ?', ['Ocarina de test']);
        self::assertNotFalse($ligne, 'Le produit doit être créé.');
        self::assertSame(1999, (int) $ligne['price_in_cents'], 'La saisie « 19,99 » doit donner 1999 centimes.');
        self::assertSame(7, (int) $ligne['stock']);
        self::assertNotEmpty($ligne['image_filename'], 'Le nom du fichier image doit être enregistré.');
        self::assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/var/uploads-test/products/'.$ligne['image_filename'], 'Le fichier doit être déposé dans var/uploads-test.');
    }

    public function testCreationAvecUnFichierNonImageEstRefusee(): void
    {
        $client = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->selectButton('Créer')->form();
        $formulaire['Product[name]'] = 'Produit sans image valide';
        $formulaire['Product[category]'] = (string) $categorie->getId()->toRfc4122();
        $formulaire['Product[description]'] = 'Description.';
        $formulaire['Product[priceInCents]'] = '10,00';
        $formulaire['Product[stock]'] = '1';
        $chemin = sys_get_temp_dir().'/'.uniqid('txt', true).'.txt';
        file_put_contents($chemin, 'ceci n\'est pas une image');
        $formulaire['Product[imageFile][file]']->upload($chemin);
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product WHERE name = ?', ['Produit sans image valide']));
    }

    /** Remplit le formulaire de création avec des valeurs valides, sans image. */
    private function formulaireDeCreation(KernelBrowser $client, string $nom): \Symfony\Component\DomCrawler\Form
    {
        $categorie = CategoryFactory::createOne();
        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->selectButton('Créer')->form();
        $formulaire['Product[name]'] = $nom;
        $formulaire['Product[category]'] = (string) $categorie->getId()->toRfc4122();
        $formulaire['Product[description]'] = 'Description.';
        $formulaire['Product[priceInCents]'] = '10,00';
        $formulaire['Product[stock]'] = '1';

        return $formulaire;
    }

    public function testCreationAvecUnJpegValide(): void
    {
        $client = $this->connecterAdmin();
        $formulaire = $this->formulaireDeCreation($client, 'Produit JPEG');
        $chemin = sys_get_temp_dir().'/'.uniqid('jpg', true).'.jpg';
        $image = imagecreatetruecolor(40, 30);
        imagejpeg($image, $chemin);
        $formulaire['Product[imageFile][file]']->upload($chemin);
        $client->submit($formulaire);

        $ligne = $this->connexion()->fetchAssociative('SELECT * FROM product WHERE name = ?', ['Produit JPEG']);
        self::assertNotFalse($ligne, 'Un JPEG valide doit être accepté.');
        self::assertMatchesRegularExpression('/\.jpe?g$/', (string) $ligne['image_filename']);
    }

    public function testFichierTexteDeguiseEnPngEstRefuse(): void
    {
        $client = $this->connecterAdmin();
        $formulaire = $this->formulaireDeCreation($client, 'Produit faux PNG');
        $chemin = sys_get_temp_dir().'/'.uniqid('faux', true).'.png';
        file_put_contents($chemin, 'texte brut, pas une image');
        $formulaire['Product[imageFile][file]']->upload($chemin);
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Formats acceptés : JPEG, PNG ou WebP.');
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product WHERE name = ?', ['Produit faux PNG']));
    }

    public function testImageDepassantLaTailleLimiteEstRefusee(): void
    {
        $client = $this->connecterAdmin();
        $formulaire = $this->formulaireDeCreation($client, 'Produit trop lourd');
        // PNG valide suivi de 2,5 Mo de remplissage : la limite est de 2 Mo.
        $chemin = sys_get_temp_dir().'/'.uniqid('lourd', true).'.png';
        file_put_contents($chemin, base64_decode(self::PNG, true).str_repeat(" ", 2_500_000));
        $formulaire['Product[imageFile][file]']->upload($chemin);
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM product WHERE name = ?', ['Produit trop lourd']));
    }

    public function testEditionAvecNouvelleImageEtNouveauPrix(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 4, 'priceInCents' => 1999]);
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/product/'.$id.'/edit');
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();
        $formulaire['Product[priceInCents]'] = '5,05';
        $formulaire['Product[imageFile][file]']->upload($this->fichierPng()->getPathname());
        $client->submit($formulaire);

        $ligne = $this->ligneProduit($id);
        self::assertSame(505, (int) $ligne['price_in_cents'], 'La saisie « 5,05 » doit donner 505 centimes.');
        self::assertNotEmpty($ligne['image_filename']);
        self::assertSame(4, (int) $ligne['stock'], 'La modification ne touche pas au stock.');
        self::assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/var/uploads-test/products/'.$ligne['image_filename']);
    }

    public function testLeFormulaireDEditionAfficheLaMiniatureEtNonLImageBrute(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['imageFilename' => 'ocarina.png']);

        $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.ea-vich-image img[src*="product_thumb"]');
        self::assertSelectorNotExists('.ea-vich-image img[src*="/uploads/products/ocarina.png"]');
    }

    public function testAjustementAvecJetonCsrfInvalideNeModifieRien(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $formulaire = $crawler->selectButton('Ajuster le stock')->form();
        $formulaire['ajustement_stock[delta]'] = '3';
        $formulaire['ajustement_stock[_token]'] = 'jeton-invalide';
        $client->submit($formulaire);

        self::assertSame(5, (int) $this->ligneProduit($id)['stock'], 'Un jeton CSRF invalide ne doit rien modifier.');
    }

    public function testDeltaHorsBornesRefuse(): void
    {
        $client = $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', '/admin/product/'.$id.'/ajuster-stock');
        $client->submitForm('Ajuster le stock', ['ajustement_stock[delta]' => '10001']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(5, (int) $this->ligneProduit($id)['stock']);
    }

    public function testAjustementDUnProduitInconnuRepond404EnPost(): void
    {
        $client = $this->connecterAdmin();

        $client->request('POST', '/admin/product/0190a0a0-0000-7000-8000-000000000000/ajuster-stock', ['ajustement_stock' => ['delta' => '1']]);

        self::assertResponseStatusCodeSame(404);
    }
}
