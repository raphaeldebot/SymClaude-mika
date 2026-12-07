<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Passerelle de simulation : redirige vers la page de banque factice interne, sans effet de bord. */
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function demarrerPaiement(Order $commande): string
    {
        return $this->urlGenerator->generate('app_paiement_factice', ['id' => $commande->getId()->toRfc4122()]);
    }

    /** Référence de transaction factice : « FAKE- » suivi de 16 caractères hexadécimaux aléatoires. */
    public function nouvelleReference(): string
    {
        return 'FAKE-'.bin2hex(random_bytes(8));
    }
}
