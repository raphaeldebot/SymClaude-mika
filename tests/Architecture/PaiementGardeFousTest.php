<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Garde-fous de l'ADR 0004 : effets de « pay » et enregistrement du paiement strictement cantonnés. */
final class PaiementGardeFousTest extends TestCase
{
    /**
     * @param list<string> $autorises chemins relatifs à src/ autorisés à contenir le motif
     *
     * @return list<string>
     */
    private function fichiersContenant(string $motif, array $autorises): array
    {
        $fautifs = [];
        foreach ((new Finder())->files()->in(__DIR__.'/../../src')->name('*.php') as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getRelativePathname());
            if (str_contains($fichier->getContents(), $motif) && !\in_array($chemin, $autorises, true)) {
                $fautifs[] = $chemin;
            }
        }

        return $fautifs;
    }

    public function testDisableCompletedEventReserveALOrderFactory(): void
    {
        self::assertSame([], $this->fichiersContenant('DISABLE_COMPLETED_EVENT', ['Factory/OrderFactory.php']));
    }

    public function testRecordPaymentReserveAuServiceDePaiementEtAuxFixtures(): void
    {
        self::assertSame([], $this->fichiersContenant('->recordPayment(', ['Service/PaiementService.php', 'Factory/OrderFactory.php']));
    }

    public function testLeTransportAsyncEstUnTransportDoctrine(): void
    {
        // Propriété d'outbox : l'email doit être écrit dans la transaction du paiement (même connexion que l'ORM).
        $dsn = (string) ($_SERVER['MESSENGER_TRANSPORT_DSN'] ?? $_ENV['MESSENGER_TRANSPORT_DSN'] ?? '');
        self::assertStringStartsWith('doctrine://', $dsn);
    }
}
