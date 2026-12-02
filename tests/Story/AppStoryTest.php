<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Intégration légère de la story de démo (base de test). */
final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaStoryCreeDeuxCategoriesEtDesDonneesCoherentes(): void
    {
        AppStory::load();
        $em = self::getContainer()->get('doctrine')->getManager();

        $categories = $em->getRepository(Category::class)->findAll();
        self::assertCount(2, $categories, 'Deux catégories de démo sont attendues (Ocarina, Pipeau).');
        $noms = array_map(static fn (Category $c): string => $c->getName(), $categories);
        self::assertEqualsCanonicalizing(['Ocarina', 'Pipeau'], $noms);

        $produits = $em->getRepository(Product::class)->findAll();
        self::assertCount(18, $produits, 'Le catalogue de démo doit compter 18 produits (12 ocarinas, 6 pipeaux).');
        $pipeau = $em->getRepository(Category::class)->findOneBy(['slug' => 'pipeau']);
        self::assertCount(6, $pipeau->getProducts(), 'La catégorie Pipeau doit compter 6 produits.');
        foreach ($produits as $produit) {
            self::assertIsInt($produit->getPriceInCents(), 'Le prix doit être un entier en centimes.');
            self::assertGreaterThan(0, $produit->getPriceInCents());
        }

        self::assertCount(2, $em->getRepository(User::class)->findAll(), 'Un client et un admin sont attendus.');
        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin@example.com']);
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
    }

    public function testLesCommandesCouvrentTousLesStatutsAvecTotauxCoherents(): void
    {
        AppStory::load();
        $commandes = self::getContainer()->get('doctrine')->getManager()->getRepository(Order::class)->findAll();

        $statuts = array_map(static fn (Order $c): OrderStatus => $c->getStatus(), $commandes);
        self::assertEqualsCanonicalizing(OrderStatus::cases(), $statuts, 'Chaque statut doit être représenté une fois.');

        foreach ($commandes as $commande) {
            $somme = 0;
            foreach ($commande->getItems() as $ligne) {
                $somme += $ligne->getUnitPriceInCents() * $ligne->getQuantity();
            }
            self::assertSame($somme, $commande->getTotalInCents(), 'Le total doit égaler la somme des lignes (centimes).');
        }
    }
}
