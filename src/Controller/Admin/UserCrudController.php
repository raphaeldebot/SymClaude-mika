<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes clients et administrateurs. Aucun mot de passe affiché ni saisi ; comptes créés par l'inscription ou les fixtures.
 *
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    public const ROLE_ADMINISTRATEUR = 'ROLE_ADMIN';

    /** @var array<string, int>|null commandes par client, calculées une fois par requête */
    private ?array $comptes = null;

    public function __construct(
        #[Autowire(service: 'monolog.logger.admin')]
        private readonly LoggerInterface $logger,
        private readonly Security $security,
        private readonly OrderRepository $commandes,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    /** Filtre texte sur les rôles : le tableau de bord l'utilise pour lister les clients (rôles sans ROLE_ADMIN). */
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(TextFilter::new('roles', 'Rôles'));
    }

    public function configureActions(Actions $actions): Actions
    {
        // Liste des commandes du client : liste « Commandes » filtrée sur l'e-mail (non modifiable, donc stable).
        $commandes = Action::new('commandes', 'Voir ses commandes', 'fa fa-receipt')
            ->linkToUrl(fn (User $utilisateur): string => $this->urlCommandesDe($utilisateur));

        // Pas de création, ni de suppression (Order.user est en RESTRICT) : ADR 0005, décision 12.
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $commandes)
            ->add(Crud::PAGE_DETAIL, $commandes);
    }

    /**
     * Le formulaire ne propose que ROLE_ADMIN : les autres rôles déjà stockés (inconnus du formulaire) sont réinjectés
     * pour ne pas être effacés silencieusement. Tout changement de rôles est journalisé (canal « admin »).
     *
     * @param User $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        /** @var list<string> $avant */
        $avant = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance)['roles'] ?? [];
        $inconnus = array_diff($avant, [self::ROLE_ADMINISTRATEUR, 'ROLE_USER']);
        $apres = array_values(array_unique([...array_diff($entityInstance->getRoles(), ['ROLE_USER']), ...$inconnus]));

        $entityInstance->setRoles($apres);

        if (array_diff($avant, ['ROLE_USER']) !== array_diff($apres, ['ROLE_USER'])) {
            $administrateur = $this->security->getUser();
            $this->logger->warning('Rôles d\'un utilisateur modifiés par l\'administration.', [
                'administrateur' => $administrateur instanceof User ? $administrateur->getId()->toRfc4122() : null,
                'utilisateur' => $entityInstance->getId()->toRfc4122(),
                'rolesAvant' => $avant,
                'rolesApres' => $apres,
            ]);
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    public function configureFields(string $pageName): iterable
    {
        // L'administrateur ne modifie pas ses propres rôles : le champ désactivé est ignoré côté serveur.
        $estSoi = Crud::PAGE_EDIT === $pageName && $this->estSaPropreFiche();

        yield IdField::new('id', 'Identifiant')->onlyOnDetail();

        // Email : identifiant de connexion, jamais modifiable.
        yield EmailField::new('email', 'Email')
            ->setDisabled();

        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');

        // Liste et fiche : badge texte « Client » / « Administrateur » (calculé, ne modifie pas les rôles).
        yield Field::new('roles', 'Profil')
            ->setTemplatePath('admin/champ/role_utilisateur.html.twig')
            ->hideOnForm();

        // ROLE_USER est implicite (jamais stocké) : seul le rôle administrateur est proposé.
        yield ChoiceField::new('roles', 'Rôles')
            ->allowMultipleChoices()
            ->setChoices(['Administrateur' => self::ROLE_ADMINISTRATEUR])
            ->setRequired(false)
            ->setDisabled($estSoi)
            ->onlyOnForms();

        yield IntegerField::new('orders', 'Commandes')
            ->formatValue(fn (mixed $valeur, User $utilisateur): int => $this->nombreDeCommandes($utilisateur))
            ->hideOnForm();

        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
    }

    private function urlCommandesDe(User $utilisateur): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(OrderCrudController::class)
            ->setAction(Action::INDEX)
            ->set('filters', ['customerEmail' => ['comparison' => '=', 'value' => $utilisateur->getEmail()]])
            ->generateUrl();
    }

    /** Un seul GROUP BY pour toute la liste (au lieu d'une requête par ligne). */
    private function nombreDeCommandes(User $utilisateur): int
    {
        $this->comptes ??= $this->commandes->compterParClient();

        return $this->comptes[$utilisateur->getId()->toRfc4122()] ?? 0;
    }

    /** Vrai si la fiche éditée est celle de l'administrateur connecté (page d'édition uniquement, l'entité y existe). */
    private function estSaPropreFiche(): bool
    {
        $utilisateurEdite = $this->getContext()?->getEntity()->getInstance();
        $utilisateurConnecte = $this->getUser();

        return $utilisateurEdite instanceof User
            && $utilisateurConnecte instanceof User
            && $utilisateurEdite->getId()->equals($utilisateurConnecte->getId());
    }
}
