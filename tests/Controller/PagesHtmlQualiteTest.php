<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Qualité du HTML rendu : balises équilibrées, identifiants uniques, absence de N+1 sur le catalogue. */
final class PagesHtmlQualiteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> */
    private function urlsPubliques(): array
    {
        $produit = ProductFactory::createOne(['stock' => 5]);

        return ['/', '/catalogue', '/produit/'.$produit->getId(), '/panier', '/connexion'];
    }

    public function testBaliseDivOuvertesEgalentFermeesSurLesPagesPubliques(): void
    {
        $client = static::createClient();

        foreach ($this->urlsPubliques() as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful("La page $url doit répondre 200.");

            // On retire scripts et commentaires avant de compter, pour ne pas fausser le décompte.
            $html = (string) preg_replace(['#<script\b.*?</script>#si', '#<!--.*?-->#s'], '', (string) $client->getResponse()->getContent());
            $ouvertes = preg_match_all('#<div\b#i', $html);
            $fermees = preg_match_all('#</div\s*>#i', $html);

            self::assertSame($ouvertes, $fermees, "Les <div> de $url doivent être équilibrées ($ouvertes ouvertes, $fermees fermées).");
        }
    }

    public function testEnteteContientLaBarreBienFermee(): void
    {
        $client = static::createClient();

        foreach ($this->urlsPubliques() as $url) {
            $crawler = $client->request('GET', $url);

            self::assertCount(1, $crawler->filter('header.entete > div.entete-barre'), "$url : .entete-barre doit être l'unique enfant direct de l'en-tête.");
            self::assertCount(0, $crawler->filter('.entete-barre main, .entete-barre footer, .entete-barre header'), "$url : .entete-barre ne doit pas avaler le contenu de la page.");
            self::assertCount(1, $crawler->filter('header.entete > div.entete-barre .entete-actions'), "$url : les actions doivent rester dans la barre.");
            self::assertCount(1, $crawler->filter('body > main#contenu'), "$url : <main> doit être un enfant direct de <body> (donc hors de l'en-tête).");
        }
    }

    public function testIdentifiantsHtmlUniquesSurLesPagesCle(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(4, ['stock' => 5]);
        $produit = ProductFactory::createOne(['stock' => 5]);

        foreach (['/', '/catalogue', '/produit/'.$produit->getId(), '/panier'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();

            $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
            $doublons = array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1));

            self::assertSame([], $doublons, "$url : identifiants HTML en double : ".implode(', ', $doublons));
        }
    }

    public function testCatalogueNAPasDeRequetesSupplementairesParProduit(): void
    {
        $client = static::createClient();

        // Requête à vide : le noyau partagé avec Foundry est redémarré avant la requête mesurée, sans les INSERT de préparation.
        $client->request('GET', '/catalogue');

        ProductFactory::createMany(3, ['stock' => 5]);
        $avecTrois = $this->nombreRequetesCatalogue($client, 3);

        ProductFactory::createMany(6, ['stock' => 5]);
        $avecNeuf = $this->nombreRequetesCatalogue($client, 9);

        self::assertSame($avecTrois, $avecNeuf, 'Le nombre de requêtes SQL de /catalogue ne doit pas dépendre du nombre de produits (N+1).');
    }

    /**
     * Pages publiques principales : accueil, catalogue, collection, fiche, guide, connexion, inscription, panier.
     *
     * @return list<string>
     */
    private function pagesAccessibilite(): array
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        ProductFactory::createMany(2, ['stock' => 5]);

        return ['/', '/catalogue', '/catalogue/categorie/'.$produit->getCategory()->getSlug(), '/produit/'.$produit->getId(), '/guide', '/connexion', '/inscription', '/panier'];
    }

    public function testChaquePagePubliqueRespecteLesRegleDeBaseDAccessibilite(): void
    {
        $client = static::createClient();

        foreach ($this->pagesAccessibilite() as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful("La page $url doit répondre 200.");
            $this->verifierRegles($crawler, $url, true);
        }
    }

    public function testPage404RespecteLesReglesDeBaseSansEnTeteNiPied(): void
    {
        // Hors mode debug, le noyau utilise la page d'erreur autonome du projet.
        $client = static::createClient(['debug' => false]);
        $crawler = $client->request('GET', '/page-qui-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        // Page autonome : un seul repère <main>, donc rien à contourner (pas de lien d'évitement).
        $this->verifierRegles($crawler, '404', false);
    }

    public function testCataloguePublieSesChangementsDansDesRegionsVocales(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(2, ['stock' => 5]);

        $crawler = $client->request('GET', '/catalogue');
        self::assertCount(1, $crawler->filter('p.nb-resultats[aria-live="polite"]'), 'Le compteur de résultats est une région vocale.');
        self::assertGreaterThanOrEqual(1, $crawler->filter('.ajout-message[aria-live="polite"]')->count(), 'Les messages d\'ajout au panier sont annoncés.');

        $crawler = $client->request('GET', '/panier');
        self::assertCount(1, $crawler->filter('main [data-controller~="live"] p.sr-only[role="status"][aria-live="polite"]'), 'Le panier annonce ses modifications.');
    }

    /** Règles vérifiables sur le HTML seul (sans navigateur) : voir la liste de vérification manuelle pour le reste. */
    private function verifierRegles(Crawler $crawler, string $page, bool $avecStructure): void
    {
        $html = $crawler->html();
        self::assertSame('fr', $crawler->filter('html')->attr('lang'), "$page : <html lang=\"fr\">.");
        self::assertMatchesRegularExpression('#width=device-width#', (string) $crawler->filter('meta[name="viewport"]')->attr('content'), "$page : balise meta viewport.");
        self::assertNotSame('', trim($crawler->filter('title')->text()), "$page : titre de page non vide.");
        self::assertCount(1, $crawler->filter('h1'), "$page : un seul h1.");
        self::assertCount(1, $crawler->filter('main'), "$page : un seul repère main.");
        self::assertCount(0, $crawler->filter('[style]'), "$page : aucun attribut style.");
        self::assertCount(0, $crawler->filter('a[href="#"]'), "$page : aucun lien href=\"#\".");
        self::assertStringNotContainsString('javascript:', $html, "$page : aucun lien javascript:.");

        // Identifiants uniques
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)), "$page : identifiants en double.");

        // Images : alt présent (vide si décorative)
        foreach ($crawler->filter('img') as $image) {
            self::assertTrue($image->hasAttribute('alt'), "$page : <img> sans attribut alt (".$image->getAttribute('src').').');
        }

        // Titres : on commence à h1, sans saut de niveau en descendant
        $niveaux = $crawler->filter('h1, h2, h3, h4, h5, h6')->each(static fn (Crawler $n): int => (int) substr($n->nodeName(), 1));
        self::assertSame(1, $niveaux[0] ?? 0, "$page : le premier titre est le h1.");
        foreach ($niveaux as $i => $niveau) {
            if ($i > 0) {
                self::assertLessThanOrEqual($niveaux[$i - 1] + 1, $niveau, "$page : saut de niveau de titre (h{$niveaux[$i - 1]} puis h$niveau).");
            }
        }

        // Champs de formulaire : un libellé (label for, label englobant, aria-label ou aria-labelledby)
        foreach ($crawler->filter('input, select, textarea') as $champ) {
            $type = strtolower($champ->getAttribute('type'));
            if (in_array($type, ['hidden', 'submit', 'button', 'image', 'reset'], true)) {
                continue;
            }
            $id = $champ->getAttribute('id');
            $nomme = '' !== trim($champ->getAttribute('aria-label')) || '' !== trim($champ->getAttribute('aria-labelledby'));
            if (!$nomme && '' !== $id) {
                $nomme = $crawler->filterXPath('//label[@for="'.$id.'"]')->count() > 0;
            }
            if (!$nomme) {
                $parent = $champ->parentNode;
                while (!$nomme && null !== $parent) {
                    $nomme = 'label' === $parent->nodeName;
                    $parent = $parent->parentNode;
                }
            }
            self::assertTrue($nomme, "$page : champ sans libellé (id « $id », name « ".$champ->getAttribute('name').' »).');
        }

        // Boutons et liens : un nom accessible
        foreach ($crawler->filter('a[href], button') as $element) {
            $courant = new Crawler($element);
            $nom = trim($element->getAttribute('aria-label')).trim($courant->text('', true)).trim($element->getAttribute('title'));
            foreach ($courant->filter('img[alt]') as $image) {
                $nom .= trim($image->getAttribute('alt'));
            }
            self::assertNotSame('', $nom, "$page : lien ou bouton sans nom accessible (".trim($element->getAttribute('class')).' '.$element->getAttribute('href').').');
        }

        // Références ARIA : chaque identifiant cité existe
        foreach (['aria-labelledby', 'aria-describedby', 'aria-controls'] as $attribut) {
            foreach ($crawler->filter("[$attribut]") as $element) {
                foreach (preg_split('/\s+/', trim($element->getAttribute($attribut))) ?: [] as $reference) {
                    self::assertContains($reference, $ids, "$page : $attribut cite l'identifiant inexistant « $reference ».");
                }
            }
        }
        foreach ($crawler->filter('label[for]') as $etiquette) {
            self::assertContains($etiquette->getAttribute('for'), $ids, "$page : label for=\"".$etiquette->getAttribute('for').'" sans champ.');
        }

        if (!$avecStructure) {
            return;
        }

        // Lien d'évitement : premier élément focalisable, vers le contenu principal
        self::assertCount(1, $crawler->filter('a.lien-evitement[href="#contenu"]'), "$page : lien d'évitement.");
        self::assertSame('lien-evitement', $crawler->filter('body a[href]')->first()->attr('class'), "$page : le lien d'évitement est le premier lien du document.");
        self::assertCount(1, $crawler->filter('main#contenu'), "$page : cible du lien d'évitement.");

        // Repères : un seul bandeau, un seul pied, navigations nommées de façon unique
        self::assertCount(1, $crawler->filter('body > header'), "$page : un seul bandeau.");
        self::assertCount(1, $crawler->filter('body > footer'), "$page : un seul pied de page.");
        $noms = [];
        foreach ($crawler->filter('nav') as $navigation) {
            $nom = trim($navigation->getAttribute('aria-label'));
            if ('' === $nom && '' !== $navigation->getAttribute('aria-labelledby')) {
                $nom = trim($crawler->filter('#'.$navigation->getAttribute('aria-labelledby'))->text('', true));
            }
            self::assertNotSame('', $nom, "$page : <nav> sans nom accessible.");
            $noms[] = $nom;
        }
        self::assertSame(array_values(array_unique($noms)), $noms, "$page : noms de navigation en double : ".implode(' | ', $noms));
    }

    private function nombreRequetesCatalogue(KernelBrowser $client, int $produitsAttendus): int
    {
        $client->enableProfiler();
        $crawler = $client->request('GET', '/catalogue');
        self::assertResponseIsSuccessful();
        self::assertCount($produitsAttendus, $crawler->filter('.ajout-panier'), 'Chaque produit doit être affiché.');

        $profil = $client->getProfile();
        self::assertNotFalse($profil, 'Le profiler doit être actif pour compter les requêtes.');

        return $profil->getCollector('db')->getQueryCount();
    }
}
