<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Adresse de livraison : objet valeur immuable, copiée dans la commande (colonnes « shipping_* »).
 * La validation des saisies est portée par le DTO ValidationCommande.
 */
#[ORM\Embeddable]
final class PostalAddress
{
    #[ORM\Column(length: 200)]
    private readonly string $recipientName;

    #[ORM\Column(length: 255)]
    private readonly string $line1;

    #[ORM\Column(length: 255, nullable: true)]
    private readonly ?string $line2;

    #[ORM\Column(length: 20)]
    private readonly string $postalCode;

    #[ORM\Column(length: 100)]
    private readonly string $city;

    #[ORM\Column(length: 2, options: ['fixed' => true])]
    private readonly string $countryCode;

    public function __construct(
        string $recipientName,
        string $line1,
        ?string $line2,
        string $postalCode,
        string $city,
        string $countryCode,
    ) {
        $this->recipientName = trim($recipientName);
        $this->line1 = trim($line1);
        $complement = null === $line2 ? '' : trim($line2);
        $this->line2 = '' === $complement ? null : $complement;
        $this->postalCode = mb_strtoupper(trim($postalCode));
        $this->city = trim($city);
        $this->countryCode = mb_strtoupper(trim($countryCode));
    }

    public function getRecipientName(): string
    {
        return $this->recipientName;
    }

    public function getLine1(): string
    {
        return $this->line1;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }
}
