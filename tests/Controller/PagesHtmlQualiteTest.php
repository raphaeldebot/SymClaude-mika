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
