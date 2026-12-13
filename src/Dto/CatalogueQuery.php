<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\TriCatalogue;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Paramètres de la page de catalogue (?q=…&page=N&tri=…&enStock=1&prixMin=…&prixMax=…).
 * Un tri inconnu, une recherche trop longue, une page invalide ou une tranche de prix incorrecte sont rejetés (404).
 * La recherche est nettoyée (espaces de bord retirés, chaîne vide = pas de recherche).
 *
 * Les prix sont saisis en euros (« 25 », « 25.5 », « 25,50 ») et conservés sous forme de chaîne :
 * la conversion en centimes ENTIERS se fait en lisant la chaîne (jamais de float), voir convertirEnCentimes().
 */
final readonly class CatalogueQuery
{
    public const RECHERCHE_LONGUEUR_MAX = 80;

    /** Borne haute d'un prix, identique à celle de Product (100 000,00 €). */
    public const PRIX_MAX_EN_CENTIMES = 10_000_000;

    /** Euros (7 chiffres au plus), séparateur « . » ou « , », 2 décimales au plus. */
    private const FORMAT_PRIX = '/^(\d{1,7})(?:[.,](\d{1,2}))?$/D';

    #[Assert\Length(max: self::RECHERCHE_LONGUEUR_MAX, maxMessage: 'La recherche ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $q;

    /** Prix minimum saisi en euros (nettoyé, null si absent). */
    public ?string $prixMin;

    /** Prix maximum saisi en euros (nettoyé, null si absent). */
    public ?string $prixMax;

    public function __construct(
        #[Assert\Positive(message: 'La page doit être un entier positif.')]
        #[Assert\LessThanOrEqual(value: 10000, message: 'La page ne peut pas dépasser {{ compared_value }}.')]
        public int $page = 1,
        public TriCatalogue $tri = TriCatalogue::Nouveautes,
        public bool $enStock = false,
        ?string $q = null,
        ?string $prixMin = null,
        ?string $prixMax = null,
    ) {
        $nettoye = null === $q ? '' : trim($q);
        $this->q = '' === $nettoye ? null : $nettoye;
        $this->prixMin = self::nettoyer($prixMin);
        $this->prixMax = self::nettoyer($prixMax);
    }

    /** Prix minimum en centimes entiers, ou null si absent ou invalide. */
    public function prixMinEnCentimes(): ?int
    {
        return null === $this->prixMin ? null : self::convertirEnCentimes($this->prixMin);
    }

    /** Prix maximum en centimes entiers, ou null si absent ou invalide. */
    public function prixMaxEnCentimes(): ?int
    {
        return null === $this->prixMax ? null : self::convertirEnCentimes($this->prixMax);
    }

    /** Vrai si un tri, un filtre, un prix ou une recherche s'écarte des valeurs par défaut (hors page). */
    public function estFiltre(): bool
    {
        return null !== $this->q || $this->enStock || TriCatalogue::Nouveautes !== $this->tri || $this->aUnFiltrePrix();
    }

    public function aUnFiltrePrix(): bool
    {
        return null !== $this->prixMin || null !== $this->prixMax;
    }

    /**
     * Convertit « 25 », « 25.5 » ou « 25,50 » (euros) en centimes entiers, sans calcul flottant ;
     * null si le format est invalide (lettres, signe, plus de 2 décimales, notation scientifique…).
     */
    public static function convertirEnCentimes(string $euros): ?int
    {
        if (1 !== preg_match(self::FORMAT_PRIX, $euros, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    #[Assert\Callback]
    public function validerPrix(ExecutionContextInterface $contexte): void
    {
        $centimes = [];
        foreach (['prixMin' => $this->prixMin, 'prixMax' => $this->prixMax] as $champ => $valeur) {
            if (null === $valeur) {
                continue;
            }
            $converti = self::convertirEnCentimes($valeur);
            if (null === $converti) {
                $contexte->buildViolation('Le prix doit être un montant en euros positif, avec au plus deux décimales.')->atPath($champ)->addViolation();
            } elseif ($converti > self::PRIX_MAX_EN_CENTIMES) {
                $contexte->buildViolation('Le prix ne peut pas dépasser 100 000 €.')->atPath($champ)->addViolation();
            } else {
                $centimes[$champ] = $converti;
            }
        }

        if (isset($centimes['prixMin'], $centimes['prixMax']) && $centimes['prixMin'] > $centimes['prixMax']) {
            $contexte->buildViolation('Le prix minimum ne peut pas dépasser le prix maximum.')->atPath('prixMin')->addViolation();
        }
    }

    private static function nettoyer(?string $valeur): ?string
    {
        $nettoye = null === $valeur ? '' : trim($valeur);

        return '' === $nettoye ? null : $nettoye;
    }
}
