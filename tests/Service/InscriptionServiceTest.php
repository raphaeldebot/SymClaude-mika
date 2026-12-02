<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\Inscription;
use App\Exception\EmailDejaUtiliseException;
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
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('hash');
        $limiter = new RateLimiterFactory(['id' => 'test', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 hour'], new InMemoryStorage());

        $service = new InscriptionService($entityManager, $hasher, $limiter);

        $this->expectException(EmailDejaUtiliseException::class);
        $service->inscrire(new Inscription('a@example.com', 'Alice', 'Martin', 'Mot-De-Passe-2026!', 'Mot-De-Passe-2026!'));
    }
}
