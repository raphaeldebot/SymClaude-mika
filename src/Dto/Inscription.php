<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\EmailDisponible;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données saisies dans le formulaire d'inscription.
 *
 * Séquence de groupes : l'existence de l'email (requête SQL, source d'énumération) n'est vérifiée
 * que si tout le reste du formulaire est valide ; un formulaire invalide ne révèle donc jamais rien du compte.
 */
#[Assert\GroupSequence(['Inscription', 'Disponibilite'])]
final readonly class Inscription
{
    /** Longueur minimale du mot de passe (en caractères). */
    public const MOT_DE_PASSE_MIN = 12;

    /** Longueur maximale (en caractères) : borne l'entropie estimée et le coût du hachage. */
    public const MOT_DE_PASSE_MAX = 128;

    public function __construct(
        #[Assert\NotBlank(message: "L'email est obligatoire.")]
        #[Assert\Email(message: "Cet email n'est pas valide.")]
        #[Assert\Length(max: 180, maxMessage: "L'email ne peut pas dépasser {{ limit }} caractères.")]
        #[EmailDisponible(groups: ['Disponibilite'])]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
        #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex(pattern: '/^[^@]*$/u', message: "Le prénom ne doit pas contenir le caractère « @ » : saisissez votre prénom, pas votre adresse email.")]
        public string $prenom = '',
        #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
        #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex(pattern: '/^[^@]*$/u', message: "Le nom ne doit pas contenir le caractère « @ » : saisissez votre nom de famille, pas votre adresse email.")]
        public string $nom = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(
            min: self::MOT_DE_PASSE_MIN,
            max: self::MOT_DE_PASSE_MAX,
            minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
            maxMessage: 'Le mot de passe ne doit pas dépasser {{ limit }} caractères.',
        )]
        #[Assert\PasswordStrength(
            minScore: Assert\PasswordStrength::STRENGTH_MEDIUM,
            message: 'Le mot de passe est trop faible : 12 caractères minimum, variez les caractères (minuscules, majuscules, chiffres, symboles) et évitez les répétitions.',
        )]
        public string $motDePasse = '',
        #[Assert\NotBlank(message: 'Veuillez confirmer le mot de passe.')]
        #[Assert\IdenticalTo(propertyPath: 'motDePasse', message: 'La confirmation ne correspond pas au mot de passe.')]
        public string $confirmation = '',
    ) {
    }
}
