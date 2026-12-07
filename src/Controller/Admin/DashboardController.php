<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord du back-office. Seuil de « stock faible » : voir SEUIL_STOCK_FAIBLE.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DashboardController extends AbstractDashboardController
{
    /** Un produit actif dont le stock est inférieur ou égal à ce seuil est signalé. */
    public const SEUIL_STOCK_FAIBLE = 3;

    public function __construct(
        private readonly OrderRepository $commandes,
        private readonly ProductRepository $produits,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'seuilStockFaible' => self::SEUIL_STOCK_FAIBLE,
            'commandesAExpedier' => $this->commandes->compterParStatut(OrderStatus::Paid),
            'commandesEnAttentePaiement' => $this->commandes->compterParStatut(OrderStatus::PendingPayment),
            'produitsEnRupture' => $this->produits->compterEnRupture(),
            'produitsStockFaible' => $this->produits->compterActifsStockFaible(self::SEUIL_STOCK_FAIBLE),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Les Flûtes Magiques — Administration');
    }

    public function configureAssets(): Assets
    {
        // Entrée dédiée : seul le double envoi CSRF de la boutique est chargé, ni Stimulus ni Turbo (ADR 0005, décision 4).
        return Assets::new()
            ->addAssetMapperEntry('admin');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        // Déconnexion depuis la boutique : la route de déconnexion n'accepte que POST.
        return parent::configureUserMenu($user)
            ->disableLogoutLink();
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits', 'fa fa-flask');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories', 'fa fa-tags');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');

        yield MenuItem::section('Clients');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');

        yield MenuItem::section('Boutique');
        yield MenuItem::linkToRoute('Retour à la boutique', 'fa fa-store', 'app_catalogue');
    }
}
