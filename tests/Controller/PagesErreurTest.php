<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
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

    /** @return iterable<string, array{int, string, string}> */
    public static function pagesParCode(): iterable
    {
        yield '404' => [404, 'Page introuvable', 'a[href="/catalogue"]'];
        yield '403' => [403, 'Accès refusé', 'a[href="/connexion"]'];
        yield '429' => [429, 'Un peu de souffle', 'a[href="/catalogue"]'];
        yield '500' => [500, 'Un incident de notre côté', 'a[href="/catalogue"]'];
    }

    #[DataProvider('pagesParCode')]
    public function testChaquePageRendUnTitreUniqueSansInformationTechnique(int $code, string $titre, string $lien): void
    {
        static::bootKernel(['debug' => false]);
        $rendu = static::getContainer()->get('error_renderer');
        $exception = new \RuntimeException('secret-interne /var/www/src/Fichier.php');
        $reponse = $rendu->render(HttpException::fromStatusCode($code, 'secret-interne', $exception));
        $html = $reponse->getAsString();

        self::assertSame($code, $reponse->getStatusCode());
        self::assertSame(1, preg_match_all('#<h1\b#', $html), 'Un seul h1.');
        self::assertStringContainsString($titre, $html);
        self::assertStringContainsString('class="code-erreur" aria-hidden="true">'.$code.'<', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);
        self::assertStringContainsString('href="/"', $html);
        self::assertStringContainsString(substr($lien, 2, -1), $html);
        foreach (['Exception', 'Stack trace', 'secret-interne', '/var/www', '.php', 'style="', '<script'] as $interdit) {
            self::assertStringNotContainsString($interdit, $html, "La page $code ne doit pas contenir « $interdit ».");
        }
        self::assertSame(preg_match_all('#<div\b#', $html), preg_match_all('#</div>#', $html));
    }

    public function testLa403ReelleSurAdminPourUnClientEstLaPagePersonnalisee(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', 'Accès refusé');
        self::assertSelectorExists('main.page-erreur a[href="/connexion"]');
        self::assertSelectorNotExists('.compteur-panier');
    }

    public function testLa404ReelleNEmetAucuneRequeteSql(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->enableProfiler();
        $client->request('GET', '/page-qui-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Page introuvable');
        $profil = $client->getProfile();
        self::assertNotFalse($profil);
        self::assertSame(0, $profil->getCollector('db')->getQueryCount(), 'La page d\'erreur ne doit lire aucune donnée en base.');
    }

    public function testLeRenduDesPagesNEmetAucuneRequeteSqlEtResteAutonome(): void
    {
        static::bootKernel(['debug' => false]);
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        $connexion->close();
        $twig = static::getContainer()->get(Environment::class);

        foreach (['error403', 'error404', 'error429', 'error500', 'error'] as $gabarit) {
            $html = $twig->render("@Twig/Exception/$gabarit.html.twig", ['status_code' => 500]);
            self::assertStringContainsString('<h1>', $html);
        }
    }

    public function testLa429DeLaRechercheNeFuiteAucunDetailInterne(): void
    {
        static::bootKernel(['debug' => false]);
        $reponse = static::getContainer()->get('error_renderer')->render(new TooManyRequestsHttpException(12, 'Trop de recherches.'));

        self::assertSame(429, $reponse->getStatusCode());
        self::assertSame(12, (int) ($reponse->getHeaders()['Retry-After'] ?? 0));
        self::assertStringNotContainsString('Trop de recherches', $reponse->getAsString());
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
