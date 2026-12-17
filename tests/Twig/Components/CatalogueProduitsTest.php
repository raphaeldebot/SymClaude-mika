<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Enum\TriCatalogue;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Twig\Components\CatalogueProduitsComponent;
use App\Service\CleLimiteur;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Catalogue à filtres dynamiques : filtres combinés, remise à la page 1, prix invalides, bornes, puces, état vide, pagination. */
final class CatalogueProduitsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    private function limiteurRecherche(): RateLimiterFactoryInterface
    {
        $limiteur = static::getContainer()->get('limiter.recherche');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiteur);

        return $limiteur;
    }

    /** Jetons restants du limiteur « recherche » pour l'IP du client de test (sans en consommer). */
    private function jetonsRestants(): int
    {
        return $this->limiteurRecherche()->create(CleLimiteur::depuisIp('127.0.0.1'))->consume(0)->getRemainingTokens();
    }

    private function ocarina(): Category
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Cerise', 'priceInCents' => 1000, 'stock' => 2]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Banane', 'priceInCents' => 2550, 'stock' => 5]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Abricot', 'priceInCents' => 9000, 'stock' => 0]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Caché', 'priceInCents' => 500, 'stock' => 9, 'active' => false]);
        $pipeau = CategoryFactory::createOne(['name' => 'Pipeau', 'slug' => 'pipeau']);
        ProductFactory::createOne(['category' => $pipeau, 'name' => 'Pipeau seul', 'priceInCents' => 3000, 'stock' => 1]);

        return $categorie;
    }

    /** @param array<string, mixed> $requete arguments de CatalogueQuery */
    private function composant(?Category $categorie, array $requete = []): TestLiveComponent
    {
        return $this->createLiveComponent(
            CatalogueProduitsComponent::class,
            ['requete' => new CatalogueQuery(...$requete), 'categorie' => $categorie],
            $this->client,
        );
    }

    /** @return list<string> */
    private static function noms(Crawler $html): array
    {
        return $html->filter('ul.grille .carte-titre')->each(static fn (Crawler $n): string => trim($n->text()));
    }

    public function testRenduInitialCollectionBornesEtAccessibilite(): void
    {
        $html = $this->composant($this->ocarina())->render()->crawler();

        // Collection courante, produits actifs seulement ; la grille garde ses 3 cartes
        self::assertSame(['Banane', 'Abricot', 'Cerise'], array_values(array_intersect(['Banane', 'Abricot', 'Cerise'], self::noms($html))));
        self::assertCount(3, $html->filter('ul.grille > li'));
        self::assertStringNotContainsString('Caché', $html->html());
        self::assertStringNotContainsString('Pipeau seul', $html->html());

        // Bornes réelles de la collection (stables), jamais le texte « 100000 »
        self::assertSame('10', $html->filter('#filtre-prix-min')->attr('placeholder'));
        self::assertSame('90', $html->filter('#filtre-prix-max')->attr('placeholder'));
        self::assertStringContainsString('De 10 € à 90 € dans cette collection', $html->filter('#filtre-prix-aide')->text());
        self::assertStringNotContainsString('100000', $html->html());

        // Compteur annoncé, repli sans JavaScript, champs accessibles, aucun attribut style
        self::assertSame('polite', $html->filter('p.nb-resultats')->attr('aria-live'));
        self::assertSame('3 pièces', trim($html->filter('p.nb-resultats')->text()));
        self::assertStringContainsString('Appliquer', $html->filter('noscript')->html());
        self::assertSame('get', strtolower((string) $html->filter('form.filtres')->attr('method')));
        self::assertSame('decimal', $html->filter('#filtre-prix-min')->attr('inputmode'));
        self::assertCount(1, $html->filter('label[for="filtre-prix-min"]'));
        self::assertSame('catalogue-filtres', $html->filter('.bouton-filtres')->attr('aria-controls'));
        self::assertSame('false', $html->filter('.bouton-filtres')->attr('aria-expanded'));
        self::assertSame('Filtres (0)', preg_replace('/\s+/', ' ', trim($html->filter('.bouton-filtres')->text())));
        self::assertSame('Afficher les 3 résultats', preg_replace('/\s+/', ' ', trim($html->filter('.filtres-fermer')->text())));
        self::assertSame(0, $html->filter('[style]')->count());
        self::assertSame(0, $html->filter('.puces-filtres')->count());
        self::assertSame(0, $html->filter('.lien-reinitialisation')->count());
        // Zone des résultats : indicateur de chargement sans changement de hauteur (classe seulement)
        self::assertSame('addClass(chargement)', $html->filter('#catalogue-resultats')->attr('data-loading'));
        // Le contrôleur d'attente des navigations ignore ce composant
        self::assertNotNull($html->filter('.catalogue-live')->attr('data-sans-attente-navigation'));
        self::assertStringContainsString('depliant', (string) $html->filter('.catalogue-live')->attr('data-controller'));
        self::assertStringContainsString('live', (string) $html->filter('.catalogue-live')->attr('data-controller'));
    }

    public function testBornesSurToutLeCatalogueSansCategorie(): void
    {
        $this->ocarina();

        $html = $this->composant(null)->render()->crawler();

        self::assertSame('10', $html->filter('#filtre-prix-min')->attr('placeholder'));
        self::assertSame('90', $html->filter('#filtre-prix-max')->attr('placeholder'));
        self::assertStringContainsString('dans le catalogue', $html->filter('#filtre-prix-aide')->text());
        self::assertContains('Pipeau seul', self::noms($html));
    }

    public function testLesBornesNeDependentPasDesAutresFiltres(): void
    {
        $composant = $this->composant($this->ocarina());
        $html = $composant->set('saisiePrixMin', '20')->render()->crawler();
        self::assertSame(['Banane', 'Abricot'], array_values(array_intersect(['Banane', 'Abricot', 'Cerise'], self::noms($html))));

        $html = $composant->set('enStock', '1')->render()->crawler();
        self::assertSame('10', $html->filter('#filtre-prix-min')->attr('placeholder'));
        self::assertSame('90', $html->filter('#filtre-prix-max')->attr('placeholder'));
    }

    public function testTriEnStockEtPrixCombines(): void
    {
        $composant = $this->composant($this->ocarina());

        $composant->set('tri', 'prix-croissant');
        $composant->set('enStock', '1');
        $html = $composant->set('saisiePrixMin', '15')->render()->crawler();

        self::assertSame(['Banane'], self::noms($html));
        self::assertSame('1 pièce en stock, à partir de 15 €', trim($html->filter('.nb-resultats')->text()));
        self::assertSame('Afficher les 1 résultat', preg_replace('/\s+/', ' ', trim($html->filter('.filtres-fermer')->text())));
        self::assertCount(1, $html->filter('select#filtre-tri option[value="prix-croissant"][selected]'));
        self::assertCount(1, $html->filter('input#filtre-stock[checked]'));
        self::assertSame('15', $html->filter('#filtre-prix-min')->attr('value'));
    }

    public function testTriPrixCroissantReordonneLaGrille(): void
    {
        $html = $this->composant($this->ocarina())->set('tri', 'prix-croissant')->render()->crawler();
        self::assertSame(['Cerise', 'Banane', 'Abricot'], self::noms($html));

        $html = $this->composant($this->categorieDeLaBase())->set('tri', 'prix-decroissant')->render()->crawler();
        self::assertSame(['Abricot', 'Banane', 'Cerise'], self::noms($html));
    }

    private function categorieDeLaBase(): Category
    {
        return static::getContainer()->get('doctrine')->getRepository(Category::class)->findOneBy(['slug' => 'ocarina']);
    }

    public function testChaqueChangementDeFiltreRevientALaPageUne(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createMany(10, ['category' => $categorie, 'stock' => 3, 'priceInCents' => 2000]);

        $page2 = $this->composant($categorie, ['page' => 2])->render()->crawler();
        self::assertStringContainsString('Page 2 sur 2', $page2->filter('.pagination')->text());
        self::assertCount(1, $page2->filter('ul.grille > li'));

        foreach ([['tri', 'nom'], ['enStock', '1'], ['saisiePrixMin', '5'], ['saisiePrixMax', '50']] as [$propriete, $valeur]) {
            $html = $this->composant($categorie, ['page' => 2])->set($propriete, $valeur)->render()->crawler();
            self::assertStringContainsString('Page 1 sur 2', $html->filter('.pagination')->text(), $propriete);
            self::assertCount(9, $html->filter('ul.grille > li'), $propriete);
        }
    }

    public function testPaginationLiensReelsEtActionLive(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createMany(10, ['category' => $categorie, 'stock' => 3, 'priceInCents' => 2000]);

        $html = $this->composant($categorie, ['tri' => TriCatalogue::Nom, 'prixMin' => '10', 'prixMax' => '25,5'])->render()->crawler();

        $suivante = $html->filter('.pagination a[rel="next"]');
        self::assertSame('/catalogue/categorie/ocarina?tri=nom&prixMin=10&prixMax=25,5&page=2', $suivante->attr('href'));
        self::assertSame('changerPage', $suivante->attr('data-live-action-param'));
        self::assertSame('2', $suivante->attr('data-live-page-param'));
        self::assertStringContainsString('live#action:prevent', (string) $suivante->attr('data-action'));
        self::assertSame(1, $html->filter('.pagination [aria-current="page"]')->count());
    }

    public function testChangerPageEtPageHorsLimites(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Ocarina', 'slug' => 'ocarina']);
        ProductFactory::createMany(10, ['category' => $categorie, 'stock' => 3]);
        $composant = $this->composant($categorie);

        $html = $composant->call('changerPage', ['page' => 2])->render()->crawler();
        self::assertStringContainsString('Page 2 sur 2', $html->filter('.pagination')->text());

        // Page au-delà de la dernière, négative ou nulle : jamais d'erreur, repli sur une page existante
        $html = $this->composant($categorie)->call('changerPage', ['page' => 999])->render()->crawler();
        self::assertStringContainsString('Page 2 sur 2', $html->filter('.pagination')->text());
        $html = $this->composant($categorie)->call('changerPage', ['page' => -4])->render()->crawler();
        self::assertStringContainsString('Page 1 sur 2', $html->filter('.pagination')->text());
        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string}> */
    public static function saisiesDePrixInvalides(): iterable
    {
        yield 'texte' => ['abc'];
        yield 'négatif' => ['-5'];
        yield 'trois décimales' => ['10.999'];
        yield 'notation scientifique' => ['1e3'];
        yield 'milliers' => ['1.000,50'];
        yield 'trop grand' => ['100000.01'];
        yield 'énorme' => ['99999999999999999999'];
        yield 'injection' => ["1' OR '1'='1"];
        yield 'balise' => ['<b>1</b>'];
    }

    #[DataProvider('saisiesDePrixInvalides')]
    public function testSaisieDePrixInvalideAfficheUneErreurSansFiltrerNiPlanter(string $saisie): void
    {
        $composant = $this->composant($this->ocarina());

        $html = $composant->set('saisiePrixMin', $saisie)->render()->crawler();

        self::assertResponseIsSuccessful();
        self::assertSame(1, $html->filter('#filtre-prix-min-erreur')->count());
        self::assertSame('true', $html->filter('#filtre-prix-min')->attr('aria-invalid'));
        self::assertStringContainsString('filtre-prix-min-erreur', (string) $html->filter('#filtre-prix-min')->attr('aria-describedby'));
        self::assertCount(3, $html->filter('ul.grille > li'), 'Aucun filtre appliqué.');
        self::assertSame(0, $html->filter('.puces-filtres')->count());
        self::assertSame('', $composant->component()->prixMin, 'Jamais copiée dans la propriété liée à l\'URL.');
        self::assertStringNotContainsString('<b>1</b>', $html->html(), 'La saisie est échappée.');
    }

    public function testSaisieInvalideConserveLeFiltreValidePrecedent(): void
    {
        $composant = $this->composant($this->ocarina());

        $composant->set('saisiePrixMin', '20');
        $html = $composant->set('saisiePrixMin', 'abc')->render()->crawler();

        self::assertSame(['Banane', 'Abricot'], array_values(array_intersect(['Banane', 'Abricot', 'Cerise'], self::noms($html))));
        self::assertSame('20', $composant->component()->prixMin);
        self::assertSame(1, $html->filter('#filtre-prix-min-erreur')->count());

        // Saisie vidée : le filtre disparaît
        $html = $composant->set('saisiePrixMin', '')->render()->crawler();
        self::assertCount(3, $html->filter('ul.grille > li'));
        self::assertSame('', $composant->component()->prixMin);
    }

    public function testMinimumSuperieurAuMaximumDonneUneErreurSansFiltrer(): void
    {
        $composant = $this->composant($this->ocarina());

        $composant->set('saisiePrixMax', '20');
        $html = $composant->set('saisiePrixMin', '50')->render()->crawler();

        self::assertSame(['Cerise'], self::noms($html), 'Seul le maximum (20 €) est appliqué.');
        self::assertStringContainsString('ne peut pas dépasser le maximum', $html->filter('#filtre-prix-min-erreur')->text());
        self::assertSame('', $composant->component()->prixMin);
        self::assertSame('20', $composant->component()->prixMax);
    }

    public function testPrixEnCentimesEntiersAvecVirguleOuPoint(): void
    {
        $categorie = $this->ocarina();
        $composant = $this->composant($categorie);

        $composant->set('saisiePrixMin', '25,5');
        $html = $composant->set('saisiePrixMax', '25.50')->render()->crawler();
        self::assertSame(['Banane'], self::noms($html), '25,50 € = 2550 centimes, bornes incluses.');

        $composant = $this->composant($categorie);
        $composant->set('saisiePrixMax', '89.99');
        self::assertSame([], self::noms($composant->set('saisiePrixMin', '25,51')->render()->crawler()));
    }

    public function testPuceParFiltreEtRetraitIndividuel(): void
    {
        $composant = $this->composant($this->ocarina(), ['q' => 'a', 'tri' => TriCatalogue::PrixCroissant, 'enStock' => true, 'prixMin' => '5', 'prixMax' => '30']);
        $html = $composant->render()->crawler();

        $puces = $html->filter('ul.puces-filtres a.puce-filtre');
        self::assertCount(5, $puces);
        $textes = $puces->each(static fn (Crawler $p): string => preg_replace('/\s+/', ' ', trim($p->text())) ?? '');
        self::assertContains('Recherche : « a » Retirer ce filtre', $textes);
        self::assertContains('Tri : Prix croissant Retirer ce filtre', $textes);
        self::assertContains('En stock Retirer ce filtre', $textes);
        self::assertContains('Prix ≥ 5 € Retirer ce filtre', $textes);
        self::assertContains('Prix ≤ 30 € Retirer ce filtre', $textes);
        self::assertSame('Filtres (5)', preg_replace('/\s+/', ' ', trim($html->filter('.bouton-filtres')->text())));

        // Chaque puce est un lien réel vers l'URL sans ce filtre, doublé d'une action Live
        $puceStock = $html->filter('a.puce-filtre[data-live-filtre-param="enStock"]');
        self::assertSame('/catalogue/categorie/ocarina?q=a&tri=prix-croissant&prixMin=5&prixMax=30', $puceStock->attr('href'));
        self::assertSame('retirer', $puceStock->attr('data-live-action-param'));
        self::assertStringContainsString('live#action:prevent', (string) $puceStock->attr('data-action'));

        $html = $composant->call('retirer', ['filtre' => 'enStock'])->render()->crawler();
        self::assertCount(4, $html->filter('a.puce-filtre'));
        self::assertSame(0, $html->filter('a.puce-filtre[data-live-filtre-param="enStock"]')->count());
        self::assertSame(0, $html->filter('input#filtre-stock[checked]')->count());

        $html = $composant->call('retirer', ['filtre' => 'prixMin'])->render()->crawler();
        self::assertSame('', (string) $html->filter('#filtre-prix-min')->attr('value'), 'Le champ est vidé avec la puce.');
        self::assertCount(3, $html->filter('a.puce-filtre'));

        // Filtre inconnu : ignoré sans erreur
        $composant->call('retirer', ['filtre' => 'inconnu']);
        self::assertResponseIsSuccessful();
    }

    public function testReinitialiserRameneALaCollectionSansFiltre(): void
    {
        $composant = $this->composant($this->ocarina(), ['q' => 'a', 'enStock' => true, 'prixMin' => '5']);
        $html = $composant->render()->crawler();
        self::assertSame('/catalogue/categorie/ocarina', $html->filter('form.filtres a.lien-reinitialisation')->attr('href'));
        self::assertSame('reinitialiser', $html->filter('a.lien-reinitialisation')->attr('data-live-action-param'));

        $html = $composant->call('reinitialiser')->render()->crawler();

        self::assertCount(3, $html->filter('ul.grille > li'));
        self::assertSame(0, $html->filter('.puces-filtres')->count());
        self::assertSame(0, $html->filter('.lien-reinitialisation')->count());
        self::assertSame('', $composant->component()->q);
        self::assertSame('', $composant->component()->prixMin);
        self::assertSame('nouveautes', $composant->component()->tri);
        self::assertNull($composant->component()->enStock);
        self::assertSame(1, $composant->component()->page);
    }

    public function testEtatVideUtileAvecReinitialisation(): void
    {
        $composant = $this->composant($this->ocarina());

        $composant->set('enStock', '1');
        $composant->set('saisiePrixMin', '80');
        $html = $composant->set('q', 'zzz')->render()->crawler();

        self::assertSame(0, $html->filter('ul.grille')->count());
        $vide = $html->filter('.etat-vide');
        self::assertStringContainsString('Aucun résultat', $vide->text());
        self::assertStringContainsString('Aucune pièce ne correspond à « zzz »', $vide->text());
        self::assertStringContainsString('orthographe', $vide->text());
        self::assertStringContainsString('En stock seulement', $vide->text());
        self::assertStringContainsString('fourchette de prix', $vide->text());
        self::assertStringContainsString('de 10 € à 90 €', $vide->text());
        self::assertSame('/catalogue/categorie/ocarina', $vide->filter('a.bouton:not(.bouton-secondaire)')->attr('href'));
        self::assertSame('/catalogue', $vide->filter('a.bouton-secondaire')->attr('href'));
        self::assertSame('0 résultat pour « zzz », en stock, à partir de 80 €', trim($html->filter('.nb-resultats')->text()));
        self::assertSame('Afficher les 0 résultat', preg_replace('/\s+/', ' ', trim($html->filter('.filtres-fermer')->text())));
        self::assertSame(1, $html->filter('#titre-sans-resultat')->count());
    }

    public function testValeursFalsifieesRetombentSurUneValeurSure(): void
    {
        $composant = $this->composant($this->ocarina());

        $html = $composant->set('tri', 'inconnu; DROP TABLE product')->render()->crawler();

        self::assertResponseIsSuccessful();
        self::assertCount(3, $html->filter('ul.grille > li'));
        self::assertSame('nouveautes', $composant->component()->tri, 'Jamais écrite dans l\'URL.');
        self::assertStringContainsString('tri par défaut', $html->filter('.filtres-avertissement')->text());
        self::assertCount(1, $html->filter('select#filtre-tri option[value="nouveautes"][selected]'));

        $composant = $this->composant($this->categorieDeLaBase());
        $html = $composant->set('enStock', 'oui')->render()->crawler();
        self::assertNull($composant->component()->enStock);
        self::assertCount(3, $html->filter('ul.grille > li'), '« oui » n\'active pas le filtre.');

        $html = $this->composant($this->categorieDeLaBase())->set('q', str_repeat('é', 500))->render()->crawler();
        self::assertSame(80, mb_strlen((string) $html->filter('#filtre-q')->attr('value')));
    }

    public function testLaRechercheEstEchappeeEtLesProduitsInactifsRestentCaches(): void
    {
        $this->ocarina();

        $html = $this->composant($this->categorieDeLaBase())->set('q', '<script>alert(1)</script>')->render()->crawler();
        self::assertStringNotContainsString('<script>alert', $html->html());
        self::assertSame(0, $html->filter('script')->count());
        self::assertStringContainsString('Aucune pièce ne correspond à « &lt;script&gt;', $html->filter('.etat-vide')->html());

        $html = $this->composant($this->categorieDeLaBase())->set('q', 'Caché')->render()->crawler();
        self::assertSame(0, $html->filter('ul.grille')->count());
    }

    public function testLaRechercheLiveRefuseeParLeLimiteurNeLanceAucuneRequeteDeProduits(): void
    {
        $composant = $this->composant($this->ocarina());
        $composant->render();

        // 60 jetons préconsommés sur la clé de l'IP du client (jamais de boucle HTTP : poste lent).
        self::assertTrue($this->limiteurRecherche()->create(CleLimiteur::depuisIp('127.0.0.1'))->consume(60)->isAccepted());

        $this->client->enableProfiler();
        $html = $composant->set('q', 'Cerise')->render()->crawler();
        $profil = $this->client->getProfile();

        self::assertNotFalse($profil);
        foreach ($profil->getCollector('db')->getQueries() as $requetes) {
            foreach ($requetes as $requete) {
                self::assertStringNotContainsStringIgnoringCase('LIKE', $requete['sql'], 'Aucune recherche SQL ne doit partir.');
                self::assertStringNotContainsString('Cerise', (string) json_encode($requete['params'] ?? []));
            }
        }
        self::assertSame([], self::noms($html));
        self::assertStringContainsString('Trop de recherches, patientez quelques secondes.', $html->filter('.filtres-avertissement')->text());
    }

    public function testSansRechercheAucunJetonNEstConsomme(): void
    {
        $composant = $this->composant($this->ocarina());
        $avant = $this->jetonsRestants();

        $composant->set('tri', 'prix-croissant')->render();
        $composant->set('enStock', '1')->render();

        self::assertSame($avant, $this->jetonsRestants());
    }

    public function testLaRechercheLiveConsommeUnJetonParRequete(): void
    {
        $composant = $this->composant($this->ocarina());
        $avant = $this->jetonsRestants();

        $html = $composant->set('q', 'Cerise')->render()->crawler();

        self::assertSame($avant - 1, $this->jetonsRestants());
        self::assertContains('Cerise', self::noms($html));
    }

    public function testLeRenduInitialDeLaPageNeConsommeQueLeJetonDuControleur(): void
    {
        $this->ocarina();
        // 59 jetons déjà pris : le GET (contrôleur : 1 jeton) passe ; un second jeton pris par le composant le ferait refuser.
        self::assertTrue($this->limiteurRecherche()->create(CleLimiteur::depuisIp('127.0.0.1'))->consume(59)->isAccepted());

        $this->client->request('GET', '/catalogue/categorie/ocarina?q=Cerise');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.carte-titre', 'Cerise');
        self::assertSelectorNotExists('.filtres-avertissement');
        self::assertSame(0, $this->jetonsRestants());
    }

    public function testUnRenduLiveFaitAuPlusSixRequetesSql(): void
    {
        $composant = $this->composant($this->ocarina());
        $composant->render();

        $this->client->enableProfiler();
        $composant->set('tri', 'prix-croissant')->render();
        $profil = $this->client->getProfile();

        self::assertNotFalse($profil);
        $nombre = $profil->getCollector('db')->getQueryCount();
        self::assertLessThanOrEqual(6, $nombre, \sprintf('%d requêtes SQL pour un rendu Live.', $nombre));
    }

}
