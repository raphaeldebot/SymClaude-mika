<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une commande : seul son propriétaire peut la consulter.
 *
 * @extends Voter<string, Order>
 */
final class CommandeVoter extends Voter
{
    public const VOIR = 'COMMANDE_VOIR';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VOIR === $attribute && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        return $utilisateur instanceof User && $subject->getUser()->getId()->equals($utilisateur->getId());
    }
}
