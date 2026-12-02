<?php

declare(strict_types=1);

namespace App\Story;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\ImagePlaceholderGenerator;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démonstration : une catégorie (Ocarina), des produits, deux comptes et des commandes
 * dans différents états (statuts atteints uniquement via le workflow).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    /**
     * [nom, description, prix en centimes, stock, actif, couleur RVB]
     *
     * @var list<array{string, string, int, int, bool, array{int, int, int}}>
     */
    private const PRODUITS = [
        ['Ocarina soprano en do, céramique émaillée, 10 trous', 'Ocarina soprano accordé en do, céramique émaillée, dix trous. Idéal pour débuter.', 3900, 25, true, [150, 75, 40]],
        ['Ocarina alto en do, céramique émaillée, 12 trous', 'Ocarina alto en do, céramique émaillée, douze trous. Sonorité ronde, étendue de deux octaves.', 5900, 18, true, [60, 110, 140]],
        ['Ocarina alto en sol, céramique, 12 trous', 'Ocarina alto en sol, céramique brute, douze trous. Timbre plus brillant.', 5500, 12, true, [110, 90, 70]],
        ['Ocarina soprano en fa, bois d\'érable, 12 trous', 'Ocarina soprano en fa taillé dans l\'érable, douze trous. Timbre chaud et doux.', 8900, 6, true, [130, 85, 45]],
        ['Ocarina basse en do, céramique, 12 trous', 'Grande ocarina basse en do, douze trous. Souffle ample, sons profonds.', 12900, 4, true, [70, 70, 95]],
        ['Ocarina double en la, céramique émaillée, 12 trous', 'Ocarina à deux chambres accordée en la, permettant les harmonies à une voix.', 14900, 3, true, [40, 100, 90]],
        ['Ocarina triple en do, céramique émaillée, 18 trous', 'Ocarina à trois chambres pour instrumentistes confirmés, dix-huit trous.', 21900, 2, true, [120, 50, 90]],
        ['Ocarina en forme de poisson, céramique, 6 trous', 'Ocarina à six trous en forme de poisson, pièce décorative et jouable.', 2900, 40, true, [30, 90, 150]],
        ['Ocarina de collection, porcelaine peinte à la main, 12 trous', 'Pièce numérotée en porcelaine peinte à la main, douze trous, présentée dans son écrin.', 34900, 1, true, [140, 40, 60]],
        ['Ocarina pendentif en laiton, 4 trous', 'Petit ocarina à quatre trous en laiton, à porter en pendentif.', 1900, 0, true, [150, 120, 40]],
        ['Ocarina alto en do, résine, 12 trous', 'Ocarina alto en do en résine, robuste et accordé avec précision.', 4500, 0, true, [80, 80, 80]],
        ['Ocarina soprano en do, terre cuite, 10 trous (ancien modèle)', 'Ancien modèle de terre cuite, retiré du catalogue.', 3200, 5, false, [100, 100, 60]],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/products')]
        private readonly string $dossierImages,
    ) {
    }

    public function build(): void
    {
        $categorie = CategoryFactory::createOne([
            'name' => 'Ocarina',
            'slug' => 'ocarina',
        ]);

        $produits = [];
        foreach (self::PRODUITS as [$nom, $description, $prix, $stock, $actif, $couleur]) {
            $produits[] = ProductFactory::createOne([
                'category' => $categorie,
                'name' => $nom,
                'description' => $description,
                'priceInCents' => $prix,
                'stock' => $stock,
                'active' => $actif,
                'imageFilename' => ImagePlaceholderGenerator::generer($this->dossierImages, $nom, $couleur),
            ]);
        }

        UserFactory::new()->admin()->avecMotDePasse('admin')->create([
            'email' => 'admin@example.com',
            'firstName' => 'Admin',
            'lastName' => 'Démo',
        ]);
        $client = UserFactory::new()->avecMotDePasse('client')->create([
            'email' => 'client@example.com',
            'firstName' => 'Claire',
            'lastName' => 'Martin',
        ]);

        $commandes = [
            OrderStatus::Cart->value => [[$produits[0], 1]],
            OrderStatus::PendingPayment->value => [[$produits[1], 1], [$produits[7], 2]],
            OrderStatus::Paid->value => [[$produits[3], 1]],
            OrderStatus::Shipped->value => [[$produits[4], 1], [$produits[2], 1]],
            OrderStatus::Cancelled->value => [[$produits[5], 1]],
            OrderStatus::Refunded->value => [[$produits[8], 1]],
        ];
        foreach ($commandes as $statut => $lignes) {
            OrderFactory::new(['user' => $client])->avecLignes($lignes, OrderStatus::from($statut))->create();
        }
    }
}
