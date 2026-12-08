<?php

declare(strict_types=1);

namespace App\Tests\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Garde-fou : avec une liste de proxys de confiance précise, un en-tête X-Forwarded-* venant
 * d'une autre adresse est ignoré (sinon un client pourrait usurper son IP et contourner les limiteurs).
 */
final class ProxysDeConfianceTest extends TestCase
{
    protected function tearDown(): void
    {
        // État statique de Request : à réinitialiser pour ne pas polluer les autres tests.
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        parent::tearDown();
    }

    private function requete(string $adresseDistante): Request
    {
        return Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => $adresseDistante,
            'HTTP_X_FORWARDED_FOR' => '203.0.113.50',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
    }

    public function testEnTeteIgnoreSiLAppelantNEstPasUnProxyDeConfiance(): void
    {
        Request::setTrustedProxies(['10.0.0.1'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $requete = $this->requete('198.51.100.7');

        self::assertSame('198.51.100.7', $requete->getClientIp());
        self::assertFalse($requete->isSecure());
    }

    public function testEnTeteCruSiLAppelantEstLeProxyDeConfiance(): void
    {
        Request::setTrustedProxies(['10.0.0.1'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $requete = $this->requete('10.0.0.1');

        self::assertSame('203.0.113.50', $requete->getClientIp());
        self::assertTrue($requete->isSecure());
    }

    public function testAucunProxyDeConfianceParDefaut(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        self::assertSame('10.0.0.1', $this->requete('10.0.0.1')->getClientIp());
    }
}
