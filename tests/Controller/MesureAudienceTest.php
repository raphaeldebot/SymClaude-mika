<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Le traceur Matomo est présent une seule fois dans chacun des trois socles de page. */
final class MesureAudienceTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaBoutiqueContientLeTraceur(): void
    {
        $client = static::createClient();
        foreach (['/', '/catalogue', '/connexion'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $this->assertTraceurUnique($client);
        }
    }

    public function testLaPageErreurContientLeTraceur(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/produit/'.UuidV7::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
        $this->assertTraceurUnique($client);
    }

    public function testLAdministrationContientLeTraceur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        foreach (['/admin', '/admin/product', '/admin/product/new'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $this->assertTraceurUnique($client);
        }
    }

    private function assertTraceurUnique(KernelBrowser $client): void
    {
        $tete = strstr((string) $client->getResponse()->getContent(), '</head>', true);
        self::assertIsString($tete);
        self::assertSame(1, substr_count($tete, '//matomo.cf2m.tech/'));
        self::assertStringContainsString("['setSiteId', '7']", $tete);
    }
}
