<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Évite l'oracle temporel sur la connexion : pour un email inconnu, on effectue
 * un hachage (même algorithme et même coût que les vrais comptes) afin que la
 * réponse prenne le même temps qu'avec un mauvais mot de passe.
 */
#[AsEventListener(event: LoginFailureEvent::class)]
final class ConnexionTempsConstantListener
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function __invoke(LoginFailureEvent $evenement): void
    {
        $exception = $evenement->getException();
        if (!$exception instanceof UserNotFoundException && !$exception->getPrevious() instanceof UserNotFoundException) {
            return;
        }

        $this->passwordHasher->hashPassword(new User(), bin2hex(random_bytes(16)));
    }
}
