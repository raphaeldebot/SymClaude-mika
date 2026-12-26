<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Service\CleLimiteur;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SecuriteControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        self::ensureKernelShutdown();
    }

    /** Préconsomme des jetons du limiteur réel pour l'IP du client de test. */
    private function preconsommer(string $limiteur, int $jetons): void
    {
        $fabrique = static::getContainer()->get('limiter.'.$limiteur);
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $fabrique);
        self::assertTrue($fabrique->create(CleLimiteur::depuisIp('127.0.0.1'))->consume($jetons)->isAccepted());
    }

    private function seConnecter(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['_username' => $email, '_password' => $motDePasse]);
    }

    /** @param array<string, string> $surcharge */
    private function soumettreInscription(KernelBrowser $client, array $surcharge = []): void
    {
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", $surcharge + [
            'inscription[email]' => 'Nouveau@Example.com',
            'inscription[prenom]' => 'Alice',
            'inscription[nom]' => 'Martin',
            'inscription[motDePasse]' => 'Flûte-Magique-2026!x',
            'inscription[confirmation]' => 'Flûte-Magique-2026!x',
        ]);
    }

    public function testConnexionReussie(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'client@example.com']);
        $this->seConnecter($client, 'client@example.com', 'motdepasse');

        self::assertResponseRedirects('/catalogue');
        $client->followRedirect();
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'client@example.com');
    }

    public function testConnexionMauvaisMotDePasse(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'client@example.com']);
        $this->seConnecter($client, 'client@example.com', 'faux');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');
        self::assertInputValueSame('_username', 'client@example.com');
    }

    public function testDeconnexion(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'client@example.com']);
        $this->seConnecter($client, 'client@example.com', 'motdepasse');
        $client->followRedirect();
        $client->submitForm('Déconnexion');

        self::assertResponseRedirects('/catalogue');
        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testInscriptionReussie(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client);

        self::assertResponseRedirects('/catalogue');
        $utilisateur = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@example.com']);
        self::assertInstanceOf(User::class, $utilisateur);
        self::assertNotSame('Flûte-Magique-2026!x', $utilisateur->getPassword());
        self::assertStringStartsWith('$', $utilisateur->getPassword());
        self::assertContains('ROLE_USER', $utilisateur->getRoles());

        $client->followRedirect();
        self::assertSelectorExists('.flash-success');
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
    }

    public function testInscriptionEmailDejaPris(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'nouveau@example.com']);
        $this->soumettreInscription($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cet email.');
    }

    public function testInscriptionMotDePasseTropFaible(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[motDePasse]' => 'password', 'inscription[confirmation]' => 'password']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'trop faible');
    }

    public function testInscriptionConfirmationDifferente(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'La confirmation ne correspond pas');
    }

    public function testCompteAnonymeRedirigeVersConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testAdminAnonymeRedirige(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }

    public function testAdminInterditAUnSimpleUtilisateur(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testInscriptionLimiteSoumissionsInvalides(): void
    {
        $client = static::createClient();
        // 120 fautes de saisie par heure et par IP sont tolérées (plafond plus large que celui des créations).
        $this->preconsommer('inscription_invalide', 119);
        $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);
        self::assertResponseStatusCodeSame(422);
        $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.flash-error', "Trop de tentatives d'inscription");
        self::assertSelectorTextContains('.flash-error', 'réessayer dans');
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    public function testTrentiemeInscriptionDeLHeureAccepteeDepuisUneMemeIp(): void
    {
        $client = static::createClient();
        $this->preconsommer('inscription', 29);
        $this->soumettreInscription($client);

        self::assertResponseRedirects('/catalogue');
    }

    public function testSondageDEmailExistantLimiteAvecLePlafondStrict(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'nouveau@example.com']);
        $this->preconsommer('inscription', 29);
        $this->soumettreInscription($client);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cet email.');
        $this->soumettreInscription($client);

        self::assertResponseStatusCodeSame(429);
        // Aucune fuite : la réponse 429 ne réaffiche pas l'erreur « compte existant ».
        self::assertSelectorTextNotContains('body', 'Un compte existe déjà');
    }

    public function testFormulaireInvalideNeRevelePasLExistenceDeLEmail(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'nouveau@example.com']);

        // Email pris + formulaire invalide, puis email libre + formulaire invalide : réponses indiscernables.
        $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);
        $codePris = $client->getResponse()->getStatusCode();
        self::assertSelectorTextNotContains('body', 'Un compte existe déjà');

        $this->soumettreInscription($client, ['inscription[email]' => 'libre@example.com', 'inscription[confirmation]' => 'Autre-Valeur-2026!y']);
        self::assertResponseStatusCodeSame($codePris);
        self::assertSame(422, $codePris);
        self::assertSelectorTextNotContains('body', 'Un compte existe déjà');
    }

    public function testApresEpuisementDuPlafondStrictMemeCodeQuelQueSoitLEmail(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'nouveau@example.com']);
        $this->preconsommer('inscription', 30);

        // Formulaire valide (email pris ou libre) et formulaire invalide (email pris ou libre) : toujours 429.
        $cas = [
            [],
            ['inscription[email]' => 'libre@example.com'],
            ['inscription[confirmation]' => 'Autre-Valeur-2026!y'],
            ['inscription[email]' => 'libre@example.com', 'inscription[confirmation]' => 'Autre-Valeur-2026!y'],
        ];
        foreach ($cas as $surcharge) {
            $this->soumettreInscription($client, $surcharge);
            self::assertResponseStatusCodeSame(429);
            self::assertTrue($client->getResponse()->headers->has('Retry-After'));
            self::assertSelectorTextContains('.flash-error', "Trop de tentatives d'inscription");
            self::assertSelectorTextNotContains('body', 'Un compte existe déjà');
        }
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'libre@example.com']));
    }

    public function testPageInscriptionDesactiveLeCacheTurbo(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        self::assertSelectorExists('meta[name="turbo-cache-control"][content="no-cache"]');
    }

    public function testMotDePasseDeOnzeCaracteresRefuse(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[motDePasse]' => 'aB3$eF6&hJ9', 'inscription[confirmation]' => 'aB3$eF6&hJ9']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'au moins 12 caractères');
    }

    public function testMotDePasseDeDouzeCaracteresAsciiTropPeuVarieRefuse(): void
    {
        // 12 caractères tous distincts mais ASCII : 78,8 bits < 80 (voir tests/fixtures/mots-de-passe.json).
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[motDePasse]' => 'aB3$eF6&hJ9(', 'inscription[confirmation]' => 'aB3$eF6&hJ9(']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'trop faible');
    }

    public function testMotDePasseTropLongRefuse(): void
    {
        $long = 'Aa1!'.str_repeat('Xy9_', 32);
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[motDePasse]' => $long, 'inscription[confirmation]' => $long]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ne doit pas dépasser 128 caractères');
    }

    public function testArobaseRefuseDansLePrenomEtLeNom(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[prenom]' => 'alice@example.com', 'inscription[nom]' => 'bob@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le prénom ne doit pas contenir le caractère « @ »');
        self::assertSelectorTextContains('body', 'Le nom ne doit pas contenir le caractère « @ »');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@example.com']));
    }

    public function testFormulaireInscriptionExposeAttributsDeSaisieEtAccessibilite(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="inscription[email]"][autocomplete="email"][autocapitalize="none"][spellcheck="false"]');
        self::assertSelectorExists('input[name="inscription[prenom]"][autocomplete="given-name"]');
        self::assertSelectorExists('input[name="inscription[nom]"][autocomplete="family-name"]');
        self::assertSelectorExists('input[name="inscription[motDePasse]"][autocomplete="new-password"][minlength="12"]');
        self::assertSelectorExists('input[name="inscription[confirmation]"][autocomplete="new-password"]');
        // Conditions visibles avant la soumission, aides JavaScript masquées sans JS.
        self::assertSelectorTextContains('.conditions-liste', 'Entre 12 et 128 caractères');
        self::assertSelectorExists('.mdp-outils[hidden]');
        self::assertSelectorNotExists('[aria-invalid="true"]');
        self::assertSelectorNotExists('[style]');
    }

    public function testErreursDeChampLieesParAriaDescribedby(): void
    {
        $client = static::createClient();
        $this->soumettreInscription($client, ['inscription[motDePasse]' => 'password', 'inscription[confirmation]' => 'password']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('input#inscription_motDePasse[aria-invalid="true"][aria-describedby~="inscription_motDePasse_erreurs"]');
        self::assertSelectorExists('ul#inscription_motDePasse_erreurs');
        self::assertSelectorExists('[role="alert"]');
    }

    public function testConnexionEmailInconnuEchoueProprement(): void
    {
        $client = static::createClient();
        $this->seConnecter($client, 'inconnu@example.com', 'nimportequoi');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');
    }
}
