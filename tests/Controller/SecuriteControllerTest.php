<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
        $client->request('GET', '/admin/test');

        self::assertResponseRedirects('/connexion');
    }

    public function testAdminInterditAUnSimpleUtilisateur(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);
        $client->request('GET', '/admin/test');

        self::assertResponseStatusCodeSame(403);
    }

    public function testInscriptionLimiteDeDebit(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 5; ++$i) {
            $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);
            self::assertResponseStatusCodeSame(422);
        }
        $this->soumettreInscription($client, ['inscription[confirmation]' => 'Autre-Valeur-2026!y']);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.flash-error', "Trop de tentatives d'inscription");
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
