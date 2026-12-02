<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Places du workflow « order_process ». Les valeurs sont les noms des places.
 *
 * Attention : aucune constante ne doit être déclarée ici, le motif
 * `App\Enum\OrderStatus::*` du workflow les prendrait pour des places.
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('order.status.'.$this->value, [], 'messages', $locale);
    }
}
