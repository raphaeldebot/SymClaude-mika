<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UtilisateurAdminControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> */
    private function roles(\App\Entity\User $utilisateur): array
    {
        $json = (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT roles FROM user WHERE id = ?', [$utilisateur->getId()->toBinary()]);

        return json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
    }

    public function testUnAdministrateurNePeutPasModifierSesPropresRoles(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);

        $crawler = $client->request('GET', '/admin/user/'.$admin->getId()->toRfc4122().'/edit');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();
        $valeurs = $formulaire->getPhpValues();
        // Envoi forcé d'une liste de rôles vide, comme le ferait un client malveillant.
        $valeurs['User']['roles'] = [];
        $valeurs['User']['firstName'] = 'Prénom modifié';
        $client->request('POST', $formulaire->getUri(), $valeurs);

        self::assertContains('ROLE_ADMIN', $this->roles($admin), 'L\'administrateur doit conserver ROLE_ADMIN.');
    }

    public function testUnAdministrateurPeutPromouvoirEtRetrograderUnAutreUtilisateur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $autre = UserFactory::createOne();

        $crawler = $client->request('GET', '/admin/user/'.$autre->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['User']['roles'] = ['ROLE_ADMIN'];
        $client->request('POST', $formulaire->getUri(), $valeurs);
        self::assertContains('ROLE_ADMIN', $this->roles($autre));

        $crawler = $client->request('GET', '/admin/user/'.$autre->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('button.action-saveAndReturn')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['User']['roles'] = [];
        $client->request('POST', $formulaire->getUri(), $valeurs);
        self::assertNotContains('ROLE_ADMIN', $this->roles($autre));
    }

    public function testAucunChampMotDePasseNiHashDansLesPages(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);
        $id = $admin->getId()->toRfc4122();

        foreach (['/admin/user', '/admin/user/'.$id, '/admin/user/'.$id.'/edit'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('input[type="password"]', $url);
            self::assertStringNotContainsString('$2y$', $client->getResponse()->getContent(), 'Aucun hash ne doit apparaître.');
            self::assertStringNotContainsString('$argon', $client->getResponse()->getContent());
        }
    }

    public function testCreationEtSuppressionDUtilisateurSontRefusees(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);
        $autre = UserFactory::createOne();

        $client->request('GET', '/admin/user/new');
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404]);

        $client->request('POST', '/admin/user/'.$autre->getId()->toRfc4122().'/delete');
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404, 405]);

        self::assertSame(2, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM user'));
    }
}
