<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\EventListener\CategorySlugListener;
use App\Repository\CategoryRepository;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Orm\EntityRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<Category> */
#[IsGranted('ROLE_ADMIN')]
final class CategoryCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setDefaultSort(['name' => 'ASC'])
            ->showEntityActionsInlined()
            ->setSearchFields(['name', 'description']);
    }

    /** @var array<string, array{total: int, actifs: int}>|null décomptes de produits par catégorie, calculés une fois par requête */
    private ?array $comptes = null;

    public function __construct(
        private readonly CategoryRepository $categories,
    ) {
    }

    /** Un seul GROUP BY pour toute la liste (au lieu d'une requête par ligne). */
    private function nombreDeProduits(Category $categorie): int
    {
        return $this->decomptes($categorie)['total'];
    }

    /** @return array{total: int, actifs: int} */
    private function decomptes(Category $categorie): array
    {
        $this->comptes ??= $this->categories->compterProduitsParCategorie();

        return $this->comptes[$categorie->getId()->toRfc4122()] ?? ['total' => 0, 'actifs' => 0];
    }

    /**
     * Slug calculé avant la validation (priorité supérieure à celle du validateur) : l'unicité et le format portent
     * sur le slug réellement enregistré, l'erreur s'affiche dans le formulaire au lieu d'une erreur SQL.
     *
     * @return FormBuilderInterface<mixed>
     */
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return parent::createNewFormBuilder($entityDto, $formOptions, $context)
            ->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $evenement): void {
                $categorie = $evenement->getData();
                if ($categorie instanceof Category && '' === $categorie->getSlug()) {
                    $categorie->setSlug(CategorySlugListener::calculerSlug($categorie->getName()));
                }
            }, 10);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Suppression par lot désactivée ; suppression unitaire masquée pour une catégorie non vide
        // (et refusée côté serveur dans deleteEntity(), ADR 0005 décision 8).
        // Collection publique (nouvel onglet) et liste des produits du back-office filtrée sur la catégorie.
        $voirCollection = Action::new('voirCollection', 'Voir la collection', 'fa fa-arrow-up-right-from-square')
            ->linkToUrl(fn (Category $categorie): string => $this->generateUrl('app_catalogue_categorie', ['slug' => $categorie->getSlug()]))
            ->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener noreferrer']);
        $voirProduits = Action::new('voirProduits', 'Voir les produits', 'fa fa-flask')
            ->linkToUrl(fn (Category $categorie): string => $this->container->get(AdminUrlGeneratorInterface::class)
                ->unsetAll()
                ->setController(ProductCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['category' => ['comparison' => '=', 'value' => $categorie->getId()->toRfc4122()]])
                ->generateUrl());

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $voirProduits)
            ->add(Crud::PAGE_INDEX, $voirCollection)
            ->add(Crud::PAGE_DETAIL, $voirProduits)
            ->add(Crud::PAGE_DETAIL, $voirCollection)
            ->update(Crud::PAGE_INDEX, Action::DELETE, fn (Action $action): Action => $action
                ->displayIf(fn (Category $categorie): bool => 0 === $this->nombreDeProduits($categorie)))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, fn (Action $action): Action => $action
                ->displayIf(fn (Category $categorie): bool => 0 === $this->nombreDeProduits($categorie)));
    }

    /**
     * @param Category $entityInstance
     */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        // Le masquage de l'action ne suffit pas (route appelable directement) : refus serveur avec message clair
        // plutôt que l'erreur SQL de la clé étrangère RESTRICT.
        if (!$entityInstance->getProducts()->isEmpty()) { // décision serveur : lecture fraîche, une seule entité
            $this->addFlash('danger', 'Cette catégorie contient des produits : déplacez-les ou supprimez-les avant de la supprimer.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->onlyOnDetail();
        yield TextField::new('name', 'Nom');

        // Création : slug saisissable, vide = calculé depuis le nom (CategorySlugListener). Édition : figé.
        yield TextField::new('slug', 'Slug')
            ->setRequired(false)
            ->setDisabled(Crud::PAGE_EDIT === $pageName)
            ->setHelp('Laisser vide : calculé depuis le nom à la création, puis figé.')
            ->hideOnIndex();

        // Description : tronquée en liste, complète en fiche et en formulaire.
        yield TextareaField::new('description', 'Description')
            ->setRequired(false)
            ->setMaxLength(90);

        yield IntegerField::new('products', 'Produits')
            ->formatValue(fn (mixed $valeur, Category $categorie): int => $this->nombreDeProduits($categorie))
            ->onlyOnIndex();

        // Colonne calculée : EasyAdmin n'applique formatValue() qu'à un champ dont la propriété est lisible (un champ
        // virtuel s'afficherait « Inaccessible »). Le slug sert de support ; sa valeur est remplacée par le décompte.
        yield TextField::new('slug', 'Actifs')
            ->formatValue(fn (mixed $valeur, Category $categorie): string => (string) $this->decomptes($categorie)['actifs'])
            ->setSortable(false)
            ->onlyOnIndex();

        yield DateTimeField::new('createdAt', 'Créée le')->hideOnForm();
        yield DateTimeField::new('updatedAt', 'Modifiée le')->hideOnForm()->hideOnIndex();
    }
}
