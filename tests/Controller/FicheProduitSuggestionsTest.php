<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Fiche produit : suggestions, bouton « Écouter » et mention de simulation sonore. */
final class FicheProduitSuggestionsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testSuggestionsDeLaMemeCategorieSansLeProduitCourant(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $courant = ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina courant']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina voisin']);
        ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Pipeau étranger']);

        $crawler = $client->request('GET', '/produit/'.$courant->getId());

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('.suggestions');
        self::assertCount(1, $section);
        self::assertCount(1, $section->filter('article.carte'));
        self::assertStringContainsString('Ocarina voisin', $section->text());
        self::assertStringNotContainsString('Ocarina courant', $section->text());
        self::assertStringNotContainsString('Pipeau étranger', $section->text());
        self::assertCount(1, $section->filter('h3.carte-titre'));
        self::assertCount(1, $crawler->filter('h1'), 'Un seul h1 par page.');
    }

    public function testSectionAbsenteSiLeProduitEstSeul(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.suggestions');
    }

    public function testIdentifiantsUniquesAvecSuggestions(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $courant = ProductFactory::createOne(['category' => $categorie]);
        ProductFactory::createMany(3, ['category' => $categorie]);

        $crawler = $client->request('GET', '/produit/'.$courant->getId());

        $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        $doublons = array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1));
        self::assertSame([], $doublons);
        self::assertCount(3, $crawler->filter('.suggestions .ajout-panier'));
    }

    public function testBoutonEcouterEtMentionDeSimulation(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne();

        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        $bouton = $crawler->filter('button[data-instrument-target="melodie"]');
        self::assertCount(1, $bouton);
        self::assertSame('false', $bouton->attr('aria-pressed'), 'Rien ne joue au chargement.');
        self::assertStringContainsString('Écouter', $bouton->text());
        self::assertStringContainsString(
            "Simulation sonore : ce n'est pas un enregistrement acoustique de l'instrument",
            $crawler->filter('.instrument-mention')->text(),
        );
        $html = (string) $client->getResponse()->getContent();
        self::assertDoesNotMatchRegularExpression('/\bautoplay\b/i', $html);
        self::assertDoesNotMatchRegularExpression('/<(audio|video)\b/i', $html);
    }

    public function testDisponibiliteMemeVocabulaireQueLaCarte(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $abondant = ProductFactory::createOne(['category' => $categorie, 'stock' => 8]);
        $rare = ProductFactory::createOne(['category' => $categorie, 'stock' => 2]);

        $client->request('GET', '/produit/'.$abondant->getId());
        self::assertSelectorTextContains('.fiche-infos .disponible', 'En stock');
        $client->request('GET', '/produit/'.$rare->getId());
        self::assertSelectorTextContains('.fiche-infos .disponible', 'Plus que 2');
    }

    public function testDescriptionEnParagraphes(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['description' => "Premier paragraphe.\n\nSecond paragraphe."]);

        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        self::assertCount(2, $crawler->filter('.fiche-description p'));
    }
}
