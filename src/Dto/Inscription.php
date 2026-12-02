<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\EmailDisponible;
use Symfony\Component\Validator\Constraints as Assert;

/** Données saisies dans le formulaire d'inscription. */
final readonly class Inscription
{
    public function __construct(
        #[Assert\NotBlank(message: "L'email est obligatoire.")]
        #[Assert\Email(message: "Cet email n'est pas valide.")]
        #[Assert\Length(max: 180, maxMessage: "L'email ne peut pas dépasser {{ limit }} caractères.")]
        #[EmailDisponible]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
        #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
        public string $prenom = '',
        #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
        #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
        public string $nom = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(min: 8, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le mot de passe est trop long.')]
        #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Le mot de passe est trop faible : mélangez lettres, chiffres et symboles.')]
        public string $motDePasse = '',
        #[Assert\NotBlank(message: 'Veuillez confirmer le mot de passe.')]
        #[Assert\IdenticalTo(propertyPath: 'motDePasse', message: 'La confirmation ne correspond pas au mot de passe.')]
        public string $confirmation = '',
    ) {
    }
}
