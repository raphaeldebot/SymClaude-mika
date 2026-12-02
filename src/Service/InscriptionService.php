<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Inscription;
use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use App\Exception\TropDInscriptionsException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Création d'un compte client à partir du formulaire d'inscription. */
final class InscriptionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly RateLimiterFactoryInterface $inscriptionLimiter,
    ) {
    }

    /**
     * Consomme une tentative d'inscription pour l'adresse IP donnée.
     *
     * @throws TropDInscriptionsException si la limite est dépassée
     */
    public function consommerTentative(?string $ip): void
    {
        if (!$this->inscriptionLimiter->create($ip ?? 'inconnue')->consume()->isAccepted()) {
            throw new TropDInscriptionsException('Trop de tentatives d\'inscription.');
        }
    }

    /** @throws EmailDejaUtiliseException si l'email est pris entre la validation et l'écriture */
    public function inscrire(Inscription $donnees): User
    {
        $utilisateur = (new User())
            ->setEmail($donnees->email)
            ->setFirstName(trim($donnees->prenom))
            ->setLastName(trim($donnees->nom))
            ->setRoles(['ROLE_USER']);
        $utilisateur->setPassword($this->passwordHasher->hashPassword($utilisateur, $donnees->motDePasse));

        try {
            $this->entityManager->persist($utilisateur);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailDejaUtiliseException('Un compte existe déjà avec cet email.', 0, $e);
        }

        return $utilisateur;
    }
}
