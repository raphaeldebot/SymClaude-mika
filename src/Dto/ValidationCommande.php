<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\PaysLivraison;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Données saisies dans le formulaire de commande (adresse de livraison et empreinte du panier affiché). */
final readonly class ValidationCommande
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le nom du destinataire est obligatoire.', normalizer: 'trim')]
        #[Assert\Length(max: 200, maxMessage: 'Le nom du destinataire ne peut pas dépasser {{ limit }} caractères.')]
        public string $nomDestinataire = '',
        #[Assert\NotBlank(message: "L'adresse est obligatoire.", normalizer: 'trim')]
        #[Assert\Length(max: 255, maxMessage: "L'adresse ne peut pas dépasser {{ limit }} caractères.")]
        public string $ligne1 = '',
        #[Assert\Length(max: 255, maxMessage: 'Le complément ne peut pas dépasser {{ limit }} caractères.')]
        public ?string $ligne2 = null,
        #[Assert\NotBlank(message: 'Le code postal est obligatoire.', normalizer: 'trim')]
        #[Assert\Length(max: 20, maxMessage: 'Le code postal ne peut pas dépasser {{ limit }} caractères.')]
        public string $codePostal = '',
        #[Assert\NotBlank(message: 'La ville est obligatoire.', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'La ville ne peut pas dépasser {{ limit }} caractères.')]
        public string $ville = '',
        #[Assert\NotBlank(message: 'Le pays est obligatoire.')]
        #[Assert\Choice(callback: [PaysLivraison::class, 'valeurs'], message: 'Nous ne livrons pas dans ce pays.')]
        public string $pays = '',
        #[Assert\Length(exactly: 64, exactMessage: "L'empreinte du panier n'est pas valide.")]
        public string $empreintePanier = '',
    ) {
    }

    /** Le format du code postal dépend du pays choisi. */
    #[Assert\Callback]
    public function validerCodePostal(ExecutionContextInterface $contexte): void
    {
        $pays = PaysLivraison::tryFrom($this->pays);
        if (null === $pays || '' === trim($this->codePostal)) {
            return;
        }

        if (1 !== preg_match($pays->motifCodePostal(), mb_strtoupper(trim($this->codePostal)))) {
            $contexte->buildViolation(\sprintf('Le code postal n\'est pas valide (exemple : %s).', $pays->exempleCodePostal()))
                ->atPath('codePostal')
                ->addViolation();
        }
    }
}
