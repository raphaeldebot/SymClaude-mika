<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\OriginePaiement;
use Twig\Attribute\AsTwigFunction;

/**
 * Origine d'une référence de paiement pour le badge du back-office (calculée, jamais stockée).
 */
final class OriginePaiementExtension
{
    #[AsTwigFunction('origine_paiement')]
    public function origine(?string $reference): ?OriginePaiement
    {
        return OriginePaiement::depuisReference($reference);
    }
}
