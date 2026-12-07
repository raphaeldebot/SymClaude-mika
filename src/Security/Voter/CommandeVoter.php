<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une commande : seul son propriétaire peut la consulter ; il ne peut la payer que
 * tant qu'elle est « en attente de paiement ».
 *
 * @extends Voter<string, Order>
 */
final class CommandeVoter extends Voter
{
    public const VOIR = 'COMMANDE_VOIR';
    public const PAYER = 'COMMANDE_PAYER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::PAYER], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof User || !$subject->getUser()->getId()->equals($utilisateur->getId())) {
            return false;
        }

        return self::PAYER !== $attribute || OrderStatus::PendingPayment === $subject->getStatus();
    }
}
