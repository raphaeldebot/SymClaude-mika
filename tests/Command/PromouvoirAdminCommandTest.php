<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PromouvoirAdminCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function executer(string $email): CommandTester
    {
        $application = new Application(self::$kernel ?? self::bootKernel());
        $testeur = new CommandTester($application->find('app:utilisateur:promouvoir-admin'));
        $testeur->execute(['email' => $email]);

        return $testeur;
    }

    /** @return list<string> rôles réellement stockés (getRoles() ajouterait ROLE_USER) */
    private function rolesEnBase(string $email): array
    {
        $json = self::getContainer()->get(Connection::class)->fetchOne('SELECT roles FROM user WHERE email = ?', [$email]);

        return json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);
    }

    public function testPromeutUnCompteExistant(): void
    {
        UserFactory::createOne(['email' => 'client@example.com']);

        $testeur = $this->executer('client@example.com');

        self::assertSame(Command::SUCCESS, $testeur->getStatusCode());
        self::assertStringContainsString('désormais administrateur', $testeur->getDisplay());
        self::assertSame(['ROLE_ADMIN'], $this->rolesEnBase('client@example.com'));
    }

    public function testNormaliseLaCasseEtLesEspacesDeLEmail(): void
    {
        UserFactory::createOne(['email' => 'client@example.com']);

        $testeur = $this->executer('  Client@Example.COM ');

        self::assertSame(Command::SUCCESS, $testeur->getStatusCode());
        self::assertSame(['ROLE_ADMIN'], $this->rolesEnBase('client@example.com'));
    }

    public function testEchoueSiLeCompteEstIntrouvable(): void
    {
        UserFactory::createOne(['email' => 'client@example.com']);

        $testeur = $this->executer('inconnu@example.com');

        self::assertSame(Command::FAILURE, $testeur->getStatusCode());
        self::assertStringContainsString('Aucun compte trouvé', $testeur->getDisplay());
        self::assertSame([], $this->rolesEnBase('client@example.com'));
    }

    public function testNeModifieRienSiDejaAdministrateur(): void
    {
        UserFactory::createOne(['email' => 'admin@example.com', 'roles' => ['ROLE_ADMIN']]);

        $testeur = $this->executer('admin@example.com');

        self::assertSame(Command::SUCCESS, $testeur->getStatusCode());
        self::assertStringContainsString('déjà administrateur', $testeur->getDisplay());
        self::assertSame(['ROLE_ADMIN'], $this->rolesEnBase('admin@example.com'));
    }

    public function testConserveLesAutresRoles(): void
    {
        UserFactory::createOne(['email' => 'client@example.com', 'roles' => ['ROLE_SUPPORT']]);

        $testeur = $this->executer('client@example.com');

        self::assertSame(Command::SUCCESS, $testeur->getStatusCode());
        self::assertSame(['ROLE_SUPPORT', 'ROLE_ADMIN'], $this->rolesEnBase('client@example.com'));
    }
}
