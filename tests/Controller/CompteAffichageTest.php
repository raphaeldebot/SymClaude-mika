<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Espace « Mon compte » : informations, accès rapide, états vides, libellés français des statuts. */
final class CompteAffichageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return iterable<string, array{OrderStatus, string}> */
    public static function statuts(): iterable
    {
        yield 'panier' => [OrderStatus::Cart, 'Panier'];
        yield 'attente' => [OrderStatus::PendingPayment, 'En attente de paiement'];
        yield 'payée' => [OrderStatus::Paid, 'Payée'];
        yield 'expédiée' => [OrderStatus::Shipped, 'Expédiée'];
        yield 'annulée' => [OrderStatus::Cancelled, 'Annulée'];
        yield 'remboursée' => [OrderStatus::Refunded, 'Remboursée'];
    }

    #[DataProvider('statuts')]
    public function testLibelleFrancaisPourChaqueStatut(OrderStatus $statut, string $libelle): void
    {
        static::bootKernel();
        $traducteur = static::getContainer()->get(TranslatorInterface::class);

        self::assertSame($libelle, $statut->trans($traducteur, 'fr'));
    }

    #[DataProvider('statuts')]
    public function testLeStatutAffichePictogrammeEtTexteSansSlugBrut(OrderStatus $statut, string $libelle): void
    {
        if (OrderStatus::Cart === $statut) {
            self::markTestSkipped('Les paniers ne sont jamais listés dans l\'historique.');
        }
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]], $statut)->create(['user' => $moi]);

        $client->loginUser($moi);
        $crawler = $client->request('GET', '/compte/commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        $badge = $crawler->filter('.statut');
        self::assertCount(1, $badge);
        self::assertStringContainsString($libelle, $badge->text());
        self::assertCount(1, $badge->filter('.statut-picto[aria-hidden="true"]'));
        self::assertStringNotContainsString($statut->value, $badge->text());

        $crawler = $client->request('GET', '/compte/commandes');
        self::assertStringContainsString($libelle, $crawler->filter('.tableau-commandes tbody')->text());
        self::assertStringNotContainsString('pending_payment', $crawler->filter('.tableau-commandes tbody')->text());
    }

    public function testCompteSansCommandeAfficheEtatVideEtAccesRapide(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['firstName' => 'Mélodie', 'lastName' => 'Souffle', 'email' => 'melodie@example.com']));

        $crawler = $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        $infos = $crawler->filter('.compte-carte dl')->text();
        self::assertStringContainsString('Mélodie', $infos);
        self::assertStringContainsString('Souffle', $infos);
        self::assertStringContainsString('melodie@example.com', $infos);
        self::assertSelectorExists('.compte-acces a[href="/compte/commandes"]');
        self::assertSelectorExists('.compte-acces a[href="/catalogue"]');
        self::assertSelectorTextContains('body', "Vous n'avez pas encore passé de commande.");
        self::assertSelectorExists('main a.bouton[href="/catalogue"]');
        self::assertSelectorNotExists('.tableau-commandes');
    }

    public function testTableauDefilantAccessibleEtIdentifiantsUniques(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]], OrderStatus::Paid)->create(['user' => $moi]);

        $client->loginUser($moi);
        foreach (['/compte', '/compte/commandes'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('.tableau-defilement[role="region"][tabindex="0"][aria-label]');
            self::assertCount(1, $crawler->filter('h1'));
            $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
            self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)), $url);
            self::assertStringNotContainsString(' style="', (string) $client->getResponse()->getContent());
        }
    }
}
