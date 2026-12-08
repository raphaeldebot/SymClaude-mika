<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Order;
use App\Entity\PostalAddress;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\CommandeVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class CommandeVoterTest extends TestCase
{
    private function commande(User $proprietaire, OrderStatus $statut): Order
    {
        $commande = new Order($proprietaire, new PostalAddress('Jeanne Martin', '1 rue des Flûtes', null, '1000', 'Bruxelles', 'BE'));
        // Statut positionné par réflexion : le setter est réservé au marking store du workflow.
        $propriete = new \ReflectionProperty(Order::class, 'status');
        $propriete->setValue($commande, $statut);

        return $commande;
    }

    private function utilisateur(): User
    {
        return (new User())->setEmail(uniqid('u', true).'@example.com')->setFirstName('A')->setLastName('B');
    }

    private function vote(?User $votant, string $attribut, Order $commande): int
    {
        $jeton = null === $votant ? new NullToken() : new UsernamePasswordToken($votant, 'main', $votant->getRoles());

        return (new CommandeVoter())->vote($jeton, $commande, [$attribut]);
    }

    public function testLeProprietairePeutVoirSaCommandeQuelQueSoitLeStatut(): void
    {
        $client = $this->utilisateur();
        foreach (OrderStatus::cases() as $statut) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($client, CommandeVoter::VOIR, $this->commande($client, $statut)), "Voir doit être accordé au statut {$statut->value}.");
        }
    }

    public function testUnAutreClientNePeutNiVoirNiPayer(): void
    {
        $commande = $this->commande($this->utilisateur(), OrderStatus::PendingPayment);
        $autre = $this->utilisateur();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($autre, CommandeVoter::VOIR, $commande));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($autre, CommandeVoter::PAYER, $commande));
    }

    public function testUnAnonymeEstRefuse(): void
    {
        $commande = $this->commande($this->utilisateur(), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, CommandeVoter::VOIR, $commande));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, CommandeVoter::PAYER, $commande));
    }

    #[DataProvider('statutsEtPayabilite')]
    public function testPayerNEstAccordeQuEnAttenteDePaiement(OrderStatus $statut, bool $attendu): void
    {
        $client = $this->utilisateur();
        $resultat = $this->vote($client, CommandeVoter::PAYER, $this->commande($client, $statut));

        self::assertSame($attendu ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $resultat);
    }

    /** @return iterable<string, array{OrderStatus, bool}> */
    public static function statutsEtPayabilite(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            yield $statut->value => [$statut, OrderStatus::PendingPayment === $statut];
        }
    }

    public function testUnAttributOuUnSujetInconnusSontIgnores(): void
    {
        $client = $this->utilisateur();
        $jeton = new UsernamePasswordToken($client, 'main', []);
        $voter = new CommandeVoter();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($jeton, $this->commande($client, OrderStatus::Cart), ['AUTRE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($jeton, new \stdClass(), [CommandeVoter::VOIR]));
    }
}
