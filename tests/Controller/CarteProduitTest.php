<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Carte produit (composant CarteProduit) : structure, disponibilité avant le bouton, aucun élément interactif imbriqué. */
final class CarteProduitTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function carte(Crawler $crawler, string $nom): Crawler
    {
        return $crawler->filter('article.carte')->reduce(static fn (Crawler $c): bool => str_contains($c->filter('.carte-titre')->text(), $nom))->first();
    }

    public function testCarteEnStockAfficheLaDisponibiliteAvantLeBouton(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Ocarina stable', 'stock' => 10, 'priceInCents' => 4590, 'imageFilename' => 'flute.jpg']);

        $carte = $this->carte($client->request('GET', '/catalogue'), 'Ocarina stable');

        self::assertCount(1, $carte);
        self::assertSelectorExists('article.carte .carte-achat > p.disponible + .ajout-panier');
        self::assertSame('En stock', trim($carte->filter('.carte-achat .disponible')->text()));
        self::assertStringContainsString("45,90\u{00A0}€", $carte->filter('.prix')->text());
        // Ordre du DOM : disponibilité puis bouton
        $html = $carte->filter('.carte-achat')->html();
        self::assertLessThan(strpos($html, '<button'), strpos($html, 'En stock'));
        self::assertSame('Ocarina stable', $carte->filter('img')->attr('alt'));
        self::assertSame('300', $carte->filter('img')->attr('width'));
        self::assertSame('300', $carte->filter('img')->attr('height'));
    }

    public function testStockFaibleEtRuptureSontAuMemeEmplacementAvantLeBouton(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Pipeau faible', 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Pipeau epuise', 'stock' => 0]);

        $crawler = $client->request('GET', '/catalogue');

        $faible = $this->carte($crawler, 'Pipeau faible');
        self::assertSame('Plus que 2', trim($faible->filter('.carte-achat .dispo-faible')->text()));
        $html = $faible->filter('.carte-achat')->html();
        self::assertLessThan(strpos($html, '<button'), strpos($html, 'Plus que 2'));

        $epuise = $this->carte($crawler, 'Pipeau epuise');
        self::assertSame(1, substr_count($epuise->text(), 'Rupture de stock'));
        $html = $epuise->filter('.carte-achat')->html();
        self::assertLessThan(strpos($html, '<button'), strpos($html, 'Rupture de stock'), 'La rupture précède le bouton, comme les autres états.');
        self::assertCount(1, $epuise->filter('.carte-achat button[disabled]'));
    }

    public function testTitreCompletEtLienPrincipalSurLeTitreSansImbrication(): void
    {
        $client = static::createClient();
        $nom = 'Grande ocarina de collection en céramique émaillée à douze trous, tonalité grave';
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'stock' => 5]);

        $carte = $this->carte($client->request('GET', '/catalogue'), 'Grande ocarina');

        self::assertSame($nom, trim($carte->filter('.carte-titre')->text()));
        $lien = $carte->filter('h2.carte-titre > a.carte-lien');
        self::assertCount(1, $lien);
        self::assertSame('/produit/'.$produit->getId(), $lien->attr('href'));
        self::assertSame($nom, $lien->attr('title'));
        self::assertCount(1, $carte->filter('a'), 'Un seul lien par carte.');
    }

    public function testAucuneImbricationDeLiensOuDeBoutonsSurLesPagesAvecCartes(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $categorie, 'stock' => 4, 'imageFilename' => 'flute.jpg']);
        $dernier = ProductFactory::createOne(['category' => $categorie, 'stock' => 0]);

        foreach (['/', '/catalogue', '/catalogue/categorie/'.$categorie->getSlug(), '/produit/'.$dernier->getId()] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('a a, a button, button a, button button'), "$url : aucun élément interactif imbriqué.");
            self::assertCount(1, $crawler->filter('h1'), "$url : un seul h1.");
            self::assertGreaterThan(0, $crawler->filter('article.carte')->count(), "$url : des cartes sont attendues.");
        }
    }

    public function testIdentifiantsDesBoutonsUniquesParPage(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(6, ['category' => CategoryFactory::createOne(), 'stock' => 5]);

        foreach (['/', '/catalogue'] as $url) {
            $ids = $client->request('GET', $url)->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
            self::assertSame(array_unique($ids), $ids, "$url : les id doivent être uniques.");
        }
    }

    public function testSuggestionsDeLaFicheUtilisentLaCarteEnQuatreColonnes(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $courant = ProductFactory::createOne(['category' => $categorie]);
        ProductFactory::createMany(4, ['category' => $categorie, 'stock' => 5]);

        $crawler = $client->request('GET', '/produit/'.$courant->getId());

        self::assertCount(4, $crawler->filter('.suggestions ul.grille.grille-quatre > li > article.carte'));
    }
}
