<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 7 : fiche produit (disponibilité, quantité, instrument) et formulaires de connexion / inscription. */
final class Lot7FicheEtComptesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testRuptureAvantLeBoutonSurLaFiche(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);
        $client->request('GET', '/produit/'.$produit->getId());

        $html = (string) $client->getResponse()->getContent();
        $debut = (int) strpos($html, 'class="ajout-panier');
        self::assertSame(1, substr_count($html, 'Rupture de stock'));
        self::assertLessThan(strpos($html, '<button', $debut), strpos($html, 'Rupture de stock', $debut));
    }

    public function testQuantiteBorneeAuStock(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 4]);
        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        $champ = $crawler->filter('.ajout-panier input[type="number"]');
        self::assertCount(1, $champ);
        self::assertSame('4', $champ->attr('max'));
        self::assertSame('1', $champ->attr('min'));
    }

    public function testInstrumentIndicationsEtMentionHonnete(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne()]);
        $crawler = $client->request('GET', '/produit/'.$produit->getId());

        $instrument = $crawler->filter('.fiche-instrument');
        self::assertStringContainsString("Faire sonner l'instrument", $instrument->text());
        self::assertCount(8, $instrument->filter('.instrument-aide kbd'));
        self::assertStringContainsString('touchez', $instrument->filter('.instrument-aide')->text());
        self::assertStringContainsString('Simulation sonore', $instrument->filter('.instrument-mention')->text());
        $actions = (string) $instrument->attr('data-action');
        foreach (['blur@window', 'visibilitychange@document', 'pagehide@window', 'turbo:before-visit@document'] as $evenement) {
            self::assertStringContainsString($evenement, $actions);
        }
        $trou = (string) $instrument->filter('.trou')->first()->attr('data-action');
        foreach (['pointercancel', 'touchcancel', 'contextmenu->instrument#bloquer'] as $evenement) {
            self::assertStringContainsString($evenement, $trou);
        }
    }

    public function testConnexionChampsEtBascule(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/connexion');

        self::assertSame('username', $crawler->filter('input[name="_username"]')->attr('autocomplete'));
        self::assertSame('current-password', $crawler->filter('input[name="_password"]')->attr('autocomplete'));
        $bascule = $crawler->filter('button[data-visibilite-mot-de-passe-target="bascule"]');
        self::assertSame('button', $bascule->attr('type'));
        self::assertSame('false', $bascule->attr('aria-pressed'));
        self::assertSame('motdepasse', $bascule->attr('aria-controls'));
        self::assertCount(0, $crawler->filter('a:contains("oublié")'));
        self::assertStringNotContainsStringIgnoringCase('mot de passe oublié', (string) $client->getResponse()->getContent());
    }

    public function testInscriptionOrdreDesChampsEtAutocomplete(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/inscription');

        $noms = $crawler->filter('form.formulaire-carte input:not([type="hidden"])')->each(static fn ($n): string => (string) $n->attr('name'));
        self::assertSame(
            ['inscription[prenom]', 'inscription[nom]', 'inscription[email]', 'inscription[motDePasse]', 'inscription[confirmation]'],
            $noms,
        );
        self::assertSame('given-name', $crawler->filter('input[name="inscription[prenom]"]')->attr('autocomplete'));
        self::assertSame('family-name', $crawler->filter('input[name="inscription[nom]"]')->attr('autocomplete'));
        self::assertSame('email', $crawler->filter('input[name="inscription[email]"]')->attr('autocomplete'));
        self::assertSame('new-password', $crawler->filter('input[name="inscription[motDePasse]"]')->attr('autocomplete'));
        $bascule = $crawler->filter('button[data-mot-de-passe-target="bascule"]');
        self::assertSame('button', $bascule->attr('type'));
        self::assertSame('false', $bascule->attr('aria-pressed'));
        self::assertStringNotContainsStringIgnoringCase('mot de passe oublié', (string) $client->getResponse()->getContent());
    }

    public function testNomAvecArobaseRefuseEnFrancais(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'inscription[prenom]' => 'Alice',
            'inscription[nom]' => 'alice@example.com',
            'inscription[email]' => 'alice@example.com',
            'inscription[motDePasse]' => 'Flûte-Magique-2026!x',
            'inscription[confirmation]' => 'Flûte-Magique-2026!x',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.champ-erreurs', 'ne doit pas contenir le caractère « @ »');
    }
}
