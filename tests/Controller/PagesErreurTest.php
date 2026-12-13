<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Pages d'erreur publiques : autonomes (ni panier, ni session, ni base). */
final class PagesErreurTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testVraie404RendLaPagePersonnaliseeSansCompteurDePanier(): void
    {
        // Hors mode debug, le noyau utilise les gabarits d'erreur du projet.
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/produit/'.UuidV7::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Page introuvable');
        self::assertSelectorNotExists('.compteur-panier');
        self::assertSelectorNotExists('[data-live-name-value="CartCounter"]');
        self::assertSelectorExists('main.page-erreur a[href="/"]');
    }

    public function testPageErreur500RendUnSeulTitreEtUnLienDeRetour(): void
    {
        static::bootKernel();
        $html = static::getContainer()->get(Environment::class)->render('@Twig/Exception/error.html.twig', ['status_code' => 500]);

        self::assertSame(1, preg_match_all('#<h1\b#', $html), 'La page d\'erreur doit avoir un seul h1.');
        self::assertStringContainsString('Erreur 500', $html);
        self::assertStringContainsString('<a class="bouton" href="/">Retour à l\'accueil</a>', $html);
        self::assertStringNotContainsString('compteur-panier', $html);
        self::assertSame(preg_match_all('#<div\b#', $html), preg_match_all('#</div>#', $html));
    }

    public function testPagesErreurIndependantesDeLaSessionEtDuPanier(): void
    {
        static::bootKernel();
        $twig = static::getContainer()->get(Environment::class);
        // Aucune requête ni session n'est disponible : le rendu ne doit pas en avoir besoin.
        self::assertNull(static::getContainer()->get('request_stack')->getCurrentRequest());

        foreach (['error404', 'error'] as $gabarit) {
            $html = $twig->render("@Twig/Exception/$gabarit.html.twig", ['status_code' => 500]);
            self::assertStringContainsString('<h1>', $html, "$gabarit doit se rendre sans session.");
        }

        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/templates/bundles/TwigBundle/Exception/_page_erreur.html.twig');
        self::assertStringNotContainsString('extends', preg_replace('#\{\#.*?\#\}#s', '', $source) ?? '', 'Le socle d\'erreur ne doit pas étendre base.html.twig.');
        self::assertStringNotContainsString('CartCounter', $source);
        self::assertStringNotContainsString('app.session', $source);
    }

    public function testLa404NeCreePasDeSessionNiNInterrogeLePanier(): void
    {
        $client = static::createClient(['debug' => false]);
        ProductFactory::createOne();
        $client->request('GET', '/produit/'.UuidV7::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
        self::assertNull($client->getCookieJar()->get('MOCKSESSID'), 'La page d\'erreur ne doit pas ouvrir de session.');
    }
}
