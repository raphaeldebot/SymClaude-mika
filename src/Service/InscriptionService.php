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
        private readonly RateLimiterFactoryInterface $inscriptionInvalideLimiter,
    ) {
    }

    /**
     * Consomme une CRÉATION de compte (formulaire valide) ou une tentative sur un email déjà pris :
     * plafond strict (30 par heure et par IP), identique à la protection historique contre l'énumération.
     *
     * @throws TropDInscriptionsException si la limite est dépassée
     */
    public function consommerCreation(?string $ip): void
    {
        $this->consommer($this->inscriptionLimiter, $ip);
    }

    /**
     * Consomme une soumission INVALIDE (faute de frappe, mot de passe refusé…) : plafond plus large
     * (120 par heure et par IP) pour ne pas bloquer un visiteur de bonne foi.
     *
     * @throws TropDInscriptionsException si la limite est dépassée
     */
    public function consommerSoumissionInvalide(?string $ip): void
    {
        $this->consommer($this->inscriptionInvalideLimiter, $ip);
    }

    /**
     * Refus immédiat si le plafond strict est déjà atteint, avant toute validation ni requête SQL :
     * même exception (donc même 429) que consommerCreation(). Ne consomme aucun jeton (consume(0)).
     *
     * @throws TropDInscriptionsException si le plafond strict est épuisé
     */
    public function verifierCreationPossible(?string $ip): void
    {
        $limite = $this->inscriptionLimiter->create(CleLimiteur::depuisIp($ip))->consume(0);
        if ($limite->getRemainingTokens() < 1) {
            $delai = max(1, $limite->getRetryAfter()->getTimestamp() - time());

            throw new TropDInscriptionsException("Trop de tentatives d'inscription.", $delai);
        }
    }

    private function consommer(RateLimiterFactoryInterface $limiteur, ?string $ip): void
    {
        $limite = $limiteur->create(CleLimiteur::depuisIp($ip))->consume();
        if (!$limite->isAccepted()) {
            $delai = max(1, $limite->getRetryAfter()->getTimestamp() - time());

            throw new TropDInscriptionsException("Trop de tentatives d'inscription.", $delai);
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
