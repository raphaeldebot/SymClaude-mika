<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\Inscription;
use App\Exception\EmailDejaUtiliseException;
use App\Exception\TropDInscriptionsException;
use App\Service\InscriptionService;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Query;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class InscriptionServiceTest extends TestCase
{
    private function limiteur(string $id, int $limite): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => $id, 'policy' => 'sliding_window', 'limit' => $limite, 'interval' => '1 hour'], new InMemoryStorage());
    }

    private function service(?EntityManagerInterface $entityManager = null): InscriptionService
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('hash');

        return new InscriptionService(
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            $hasher,
            $this->limiteur('strict', 2),
            $this->limiteur('large', 20),
        );
    }

    public function testUneViolationDUniciteDevientUneExceptionMetier(): void
    {
        $pilote = new class('doublon') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return null;
            }
        };
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException(new UniqueConstraintViolationException($pilote, new Query('INSERT', [], [])));

        $this->expectException(EmailDejaUtiliseException::class);
        $this->service($entityManager)->inscrire(new Inscription('a@example.com', 'Alice', 'Martin', 'Mot-De-Passe-2026!', 'Mot-De-Passe-2026!'));
    }

    public function testVerifierCreationPossibleNeConsommeAucunJeton(): void
    {
        $service = $this->service();
        for ($i = 0; $i < 10; ++$i) {
            $service->verifierCreationPossible('203.0.113.7');
        }

        // Les deux jetons du plafond strict sont encore disponibles.
        $service->consommerCreation('203.0.113.7');
        $service->consommerCreation('203.0.113.7');
        $this->expectException(TropDInscriptionsException::class);
        $service->consommerCreation('203.0.113.7');
    }

    public function testVerifierCreationPossibleRefuseQuandLePlafondEstEpuise(): void
    {
        $service = $this->service();
        $service->consommerCreation('203.0.113.7');
        $service->consommerCreation('203.0.113.7');

        try {
            $service->verifierCreationPossible('203.0.113.7');
            self::fail('Le plafond strict épuisé doit lever TropDInscriptionsException.');
        } catch (TropDInscriptionsException $e) {
            self::assertGreaterThanOrEqual(1, $e->delaiEnSecondes);
        }

        // Une autre IP n'est pas touchée.
        $service->verifierCreationPossible('203.0.113.8');
    }
}
