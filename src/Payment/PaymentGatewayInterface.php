<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement. Elle ne porte que le démarrage du paiement ; la confirmation (bouton de la banque
 * factice, webhook Stripe) aboutit toujours à PaiementService::confirmer() (ADR 0004).
 */
interface PaymentGatewayInterface
{
    /** Démarre le paiement de la commande et renvoie l'URL où rediriger le client. */
    public function demarrerPaiement(Order $commande): string;
}
