<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\CleLimiteur;
use App\Twig\Components\RechercheEnteteComponent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Recherche prédictive de l'en-tête : rendu du composant Live selon la saisie. */
final class RechercheEnteteTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    /** Un client par test (créé avant les fabriques) ; limiteurs vidés pour ne rien hériter d'un test précédent. */
    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    private function rendre(string $q): Crawler
    {
        return $this->createLiveComponent(RechercheEnteteComponent::class, [], $this->client)->set('q', $q)->render()->crawler();
    }

    public function testMoinsDeDeuxCaracteresAucuneSuggestion(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina un']);

        foreach (['', 'o', ' o ', '  '] as $saisie) {
            $html = $this->rendre($saisie);
            self::assertCount(0, $html->filter('[role="option"]'), \sprintf('Saisie « %s »', $saisie));
            self::assertNotNull($html->filter('.recherche-popup')->attr('hidden'));
            self::assertSame('false', $html->filter('input[role="combobox"]')->attr('aria-expanded'));
            self::assertSame('', trim($html->filter('[role="status"]')->text()));
        }
    }

    public function testAttributsAriaEtStructureDuChamp(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina un']);

        $html = $this->rendre('oc');
        $champ = $html->filter('input[role="combobox"]');

        self::assertSame('q', $champ->attr('name'));
        self::assertSame('search', $champ->attr('type'));
        self::assertSame('list', $champ->attr('aria-autocomplete'));
        self::assertSame('true', $champ->attr('aria-expanded'));
        self::assertSame('recherche-suggestions', $champ->attr('aria-controls'));
        self::assertSame('debounce(300)|q', $champ->attr('data-model'));
        self::assertSame('recherche-suggestions', $html->filter('[role="listbox"]')->attr('id'));
        self::assertSame('polite', $html->filter('[role="status"]')->attr('aria-live'));
        self::assertSame('Effacer la recherche', trim($html->filter('.recherche-efface .sr-only')->text()));

        // Identifiants uniques
        $ids = $html->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        self::assertSame($ids, array_values(array_unique($ids)));
    }

    public function testSuggestionsProduitNomCategoriePrixLienEtRupture(): void
    {
        $ocarina = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $enStock = ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina céramique', 'priceInCents' => 3900, 'stock' => 4]);
        $rupture = ProductFactory::createOne(['category' => $ocarina, 'name' => 'Ocarina épuisé', 'priceInCents' => 12050, 'stock' => 0]);

        $html = $this->rendre('ocarina');
        $options = $html->filter('a[role="option"]');

        self::assertCount(3, $options, '2 produits et la collection « Ocarina ».');
        $produit = $html->filter('#recherche-option-p-'.$enStock->getId()->toRfc4122());
        self::assertSame('/produit/'.$enStock->getId()->toRfc4122(), $produit->attr('href'));
        self::assertSame('-1', $produit->attr('tabindex'));
        self::assertSame('false', $produit->attr('aria-selected'));
        self::assertStringContainsString('Ocarina céramique', $produit->text());
        self::assertStringContainsString('Ocarina', $produit->filter('.recherche-detail')->text());
        self::assertStringContainsString("39,00\u{00A0}€", $produit->text());
        self::assertStringContainsString('En stock', $produit->text());

        $epuise = $html->filter('#recherche-option-p-'.$rupture->getId()->toRfc4122());
        self::assertStringContainsString('Rupture de stock', $epuise->text());
        self::assertStringContainsString("120,50\u{00A0}€", $epuise->text());

        self::assertSame('/catalogue/categorie/ocarina', $html->filter('#recherche-option-c-ocarina')->attr('href'));
        self::assertStringContainsString('3 suggestions disponibles', $html->filter('[role="status"]')->text());
        self::assertSame('Voir tous les résultats', trim($html->filter('button.recherche-tout')->text()));
        self::assertSame('submit', $html->filter('button.recherche-tout')->attr('type'));
    }

    public function testCollectionProposeePourUnNomDeCategorie(): void
    {
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Flûte douce']);

        $html = $this->rendre('pipe');

        self::assertSame('/catalogue/categorie/pipeau', $html->filter('#recherche-option-c-pipeau')->attr('href'));
    }

    public function testLimiteDeSixProduitsEtTroisCollections(): void
    {
        foreach (range(1, 5) as $i) {
            $categorie = CategoryFactory::createOne(['name' => \sprintf('Famille %d', $i), 'slug' => \sprintf('famille-%d', $i)]);
            foreach (range(1, 3) as $j) {
                ProductFactory::createOne(['category' => $categorie, 'name' => \sprintf('Famille flûte %d-%d', $i, $j)]);
            }
        }

        $html = $this->rendre('famille');

        self::assertCount(6, $html->filter('a[role="option"][id^="recherche-option-p-"]'));
        self::assertCount(3, $html->filter('a[role="option"][id^="recherche-option-c-"]'));
    }

    public function testProduitsInactifsJamaisExposes(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        $cache = ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina secret', 'active' => false]);
        $inactive = CategoryFactory::createOne(['name' => 'Ocarina fantôme', 'slug' => 'ocarina-fantome']);
        ProductFactory::createOne(['category' => $inactive, 'name' => 'Autre', 'active' => false]);

        $html = $this->rendre('ocarina');

        self::assertCount(0, $html->filter('a[role="option"]'));
        self::assertStringNotContainsString('secret', $html->html());
        self::assertStringNotContainsString($cache->getId()->toRfc4122(), $html->html());
        self::assertStringNotContainsString('fantome', $html->html());
    }

    public function testAucunResultat(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie]);

        $html = $this->rendre('zzzz');

        self::assertCount(0, $html->filter('a[role="option"]'));
        self::assertNull($html->filter('.recherche-popup')->attr('hidden'));
        self::assertStringContainsString('Aucune pièce ne correspond à « zzzz »', $html->filter('.recherche-message')->text());
        self::assertSame(0, $html->filter('button.recherche-tout')->count());
        self::assertStringContainsString('Aucune pièce ne correspond', $html->filter('[role="status"]')->text());
    }

    public function testLeTermeSaisiEstEchappe(): void
    {

        $html = $this->rendre('<script>alert(1)</script>');
        $brut = $html->outerHtml();

        self::assertStringNotContainsString('<script>', $brut);
        self::assertStringContainsString('&lt;script&gt;', $brut);
        self::assertCount(0, $html->filter('script'));
    }

    public function testSaisieTropLongueTronqueeSansErreur(): void
    {

        $html = $this->rendre(str_repeat('a', 500));

        self::assertSame(80, mb_strlen((string) $html->filter('.recherche-popup')->attr('data-requete')));
    }

    public function testLaValeurPreremplieParLaPageNeLanceAucuneRecherche(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina un']);

        $html = $this->createLiveComponent(RechercheEnteteComponent::class, ['q' => 'ocarina'], $this->client)->render()->crawler();

        self::assertSame('ocarina', $html->filter('input[role="combobox"]')->attr('value'));
        self::assertCount(0, $html->filter('a[role="option"]'));
        self::assertNotNull($html->filter('.recherche-popup')->attr('hidden'));
    }

    public function testLimiteDe120SuggestionsParMinuteEtParIp(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Ocarina un']);

        // 120 jetons préconsommés sur la clé de l'IP du client (jamais 121 requêtes HTTP : poste lent, fenêtre glissante).
        $limiteur = static::getContainer()->get('limiter.suggestions');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiteur);
        self::assertTrue($limiteur->create(CleLimiteur::depuisIp('127.0.0.1'))->consume(120)->isAccepted());

        $html = $this->createLiveComponent(RechercheEnteteComponent::class, [], $this->client)->set('q', 'ocarina')->render()->crawler();

        self::assertCount(0, $html->filter('a[role="option"]'));
        self::assertStringContainsString('Trop de recherches, patientez quelques secondes.', $html->filter('.recherche-message')->text());
        self::assertStringContainsString('Trop de recherches', $html->filter('[role="status"]')->text());
        self::assertNull($html->filter('.recherche-popup')->attr('hidden'));
    }

    public function testLeLimiteurNEstPasConsommeSousDeuxCaracteres(): void
    {
        $limiteur = static::getContainer()->get('limiter.suggestions');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiteur);
        // 119 jetons consommés : un caractère ne doit pas consommer le dernier, 2 caractères oui (et ensuite la limite joue).
        self::assertTrue($limiteur->create(CleLimiteur::depuisIp('127.0.0.1'))->consume(119)->isAccepted());

        $composant = $this->createLiveComponent(RechercheEnteteComponent::class, [], $this->client);
        $composant->set('q', 'o')->render();
        $composant->set('q', 'oc')->render();
        $html = $this->createLiveComponent(RechercheEnteteComponent::class, [], $this->client)->set('q', 'oc')->render()->crawler();

        self::assertStringContainsString('Trop de recherches', $html->filter('.recherche-message')->text());
    }
}
