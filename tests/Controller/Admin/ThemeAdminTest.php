<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Thème Sylphéa du back-office (ADR 0007, § 6) : feuille admin.css référencée, police Inter servie par le bundle,
 * aucune ressource externe, marque dans le titre, retour à la boutique, schéma selon le système.
 */
final class ThemeAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeBackOfficeReferenceLaFeuilleSylpheaSansRessourceExterne(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        $feuilles = $crawler->filter('link[rel="stylesheet"]')->extract(['href']);
        self::assertNotEmpty(array_filter($feuilles, static fn (string $href): bool => str_contains($href, 'styles/admin')), 'admin.css doit être référencée.');

        $urlsExternes = $crawler->filter('link[href], script[src], img[src]')->each(
            static fn (Crawler $noeud): string => (string) ($noeud->attr('href') ?? $noeud->attr('src')),
        );
        foreach ($urlsExternes as $url) {
            self::assertDoesNotMatchRegularExpression('#^(https?:)?//#', $url, sprintf('Ressource externe : %s', $url));
        }

        foreach (['fonts.bunny.net', 'googleapis', 'gstatic', 'jsdelivr', 'unpkg', 'cdn.'] as $hote) {
            self::assertStringNotContainsStringIgnoringCase($hote, $html);
        }
    }

    public function testLaPoliceInterEstServieParLeBundle(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $client->request('GET', '/admin');

        $precharges = $crawler->filter('link[rel="preload"][as="font"]')->extract(['href']);
        self::assertNotEmpty(array_filter($precharges, static fn (string $href): bool => str_contains($href, 'inter-latin')));
    }

    public function testLaMarqueSylpheaEtLeRetourBoutiqueSontPresents(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $client->request('GET', '/admin');

        self::assertGreaterThan(0, $crawler->filter('.sylphea-marque svg')->count());
        self::assertStringContainsString('Sylphéa — Administration', (string) $client->getResponse()->getContent());
        // linkToRoute() passe par le routage du tableau de bord (routeName=app_accueil), comme les autres entrées.
        self::assertStringContainsString('routeName=app_accueil', (string) $crawler->filter('a:contains("Retour à la boutique")')->attr('href'));
        self::assertStringContainsString('data-ea-default-color-scheme="auto"', (string) $client->getResponse()->getContent());
    }

    public function testUnSimpleUtilisateurRecoit403SansThemeCharge(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnVisiteurEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }
}
