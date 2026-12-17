<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\Admin\TableauDeBordService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\ColorScheme;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\GrayScale;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord du back-office. Indicateurs et définitions : TableauDeBordService (ADR 0007, § 7).
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly TableauDeBordService $tableauDeBord,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'tableauDeBord' => $this->tableauDeBord->calculer(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        // Titre rendu brut par EasyAdmin : le monogramme est un gabarit constant, aucune donnée saisie n'y entre.
        $titre = '<span class="sylphea-marque">'.$this->renderView('_partiels/logo.html.twig').'<span>Sylphéa — Administration</span></span>';

        // Thème natif (ADR 0007, § 6) : Font::Inter uniquement (jamais une chaîne, qui charge Bunny Fonts).
        // Couleur principale : jade en schéma clair, or en schéma sombre. Schéma selon le système.
        return Dashboard::new()
            ->setTitle($titre)
            ->setFaviconPath('/favicon.svg')
            ->setDefaultColorScheme(ColorScheme::AUTO)
            ->setTheme(
                Theme::new()
                    ->primaryColor('#253D30', dark: '#C9A96E')
                    ->grays(GrayScale::OLIVE)
                    ->radius('sm')
                    ->font(Font::Inter),
            );
    }

    public function configureAssets(): Assets
    {
        // Entrée dédiée : seul le double envoi CSRF de la boutique est chargé, ni Stimulus ni Turbo (ADR 0005, décision 4).
        // La feuille du thème Sylphéa est ajoutée par addCssFile() : un import CSS depuis le JavaScript n'est pas
        // supporté par l'importmap. Elle est servie après le thème natif, donc ses jetons le surchargent.
        return Assets::new()
            ->addAssetMapperEntry('admin')
            ->addCssFile('styles/admin.css');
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
        yield MenuItem::linkToRoute('Retour à la boutique', 'fa fa-store', 'app_accueil');
    }
}
