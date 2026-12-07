<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Origine d'un paiement, déduite du préfixe de `Order::paymentReference`.
 *
 * Valeur purement calculée pour l'affichage du back-office : jamais stockée en base.
 */
enum OriginePaiement
{
    case Simule;
    case Manuel;
    case Demo;
    case Passerelle;

    /** Retourne null si la commande n'a pas encore de référence de paiement. */
    public static function depuisReference(?string $reference): ?self
    {
        if (null === $reference || '' === $reference) {
            return null;
        }

        return match (true) {
            str_starts_with($reference, 'FAKE-') => self::Simule,
            str_starts_with($reference, 'MANUEL-') => self::Manuel,
            str_starts_with($reference, 'DEMO-') => self::Demo,
            default => self::Passerelle,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Simule => 'Simulé',
            self::Manuel => 'Manuel',
            self::Demo => 'Démo',
            self::Passerelle => 'Passerelle',
        };
    }

    /** Variante de badge (EasyAdmin / Bootstrap) : l'avertissement est réservé au paiement simulé. */
    public function couleur(): string
    {
        return match ($this) {
            self::Simule => 'warning',
            self::Manuel => 'info',
            self::Demo => 'secondary',
            self::Passerelle => 'success',
        };
    }

    public function infobulle(): string
    {
        return match ($this) {
            self::Simule => 'Paiement simulé : aucun encaissement réel',
            self::Manuel => 'Paiement constaté hors passerelle, saisi par un administrateur',
            self::Demo => 'Commande de démonstration des fixtures',
            self::Passerelle => 'Paiement encaissé par la passerelle',
        };
    }
}
