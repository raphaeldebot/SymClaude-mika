<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'password' => $this->hacher('motdepasse'),
            'roles' => [],
        ];
    }

    /** Définit le mot de passe en clair, hashé avant stockage. */
    public function avecMotDePasse(string $motDePasse): static
    {
        return $this->with(['password' => $this->hacher($motDePasse)]);
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    private function hacher(string $motDePasse): string
    {
        return $this->passwordHasher->hashPassword(new User(), $motDePasse);
    }
}
