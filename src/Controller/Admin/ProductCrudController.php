<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Exception\StockInsuffisantException;
use App\Form\Admin\AjustementStockType;
use App\Form\Admin\Model\AjustementStock;
use App\Repository\OrderItemRepository;
use App\Service\Admin\StockService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/** @extends AbstractCrudController<Product> */
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('Produits')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'description'])
            ->setPaginatorPageSize(30);
    }

    /** @var array<string, true>|null produits déjà commandés, calculés une fois par requête */
    private ?array $produitsCommandes = null;

    public function __construct(
        private readonly OrderItemRepository $lignesCommande,
        private readonly StockService $stockService,
    ) {
    }

    /** Jointure sur la catégorie : évite une requête par ligne pour afficher le nom. */
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $this->produitsCommandes = null;

        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.category', 'categorie_liste')
            ->addSelect('categorie_liste');
    }

    public function configureActions(Actions $actions): Actions
    {
        $ajusterStock = Action::new('ajusterStock', 'Ajuster le stock', 'fa fa-boxes-stacked')
            ->linkToCrudAction('ajusterStock');

        // Suppression par lot désactivée ; suppression unitaire masquée pour un produit déjà commandé
        // (et refusée côté serveur dans deleteEntity()).
        // Une seule requête pour toute la liste ; deleteEntity() refait le contrôle autoritaire.
        $supprimable = function (Product $produit): bool {
            $this->produitsCommandes ??= $this->lignesCommande->identifiantsProduitsCommandes();

            return !isset($this->produitsCommandes[$produit->getId()->toRfc4122()]);
        };

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $ajusterStock)
            ->add(Crud::PAGE_DETAIL, $ajusterStock)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf($supprimable))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf($supprimable));
    }

    /**
     * @param Product $entityInstance
     */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($this->lignesCommande->existePourProduit($entityInstance->getId())) {
            $this->addFlash('danger', 'Ce produit figure dans des commandes : désactivez-le plutôt que de le supprimer.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    /** Page de l'ajustement relatif du stock (formulaire protégé par le jeton CSRF « submit »). */
    #[AdminRoute('/{id}/ajuster-stock', name: 'ajuster_stock', options: ['requirements' => ['id' => Requirement::UUID]])]
    public function ajusterStock(Request $request, Product $product): Response
    {
        $ajustement = new AjustementStock();
        $formulaire = $this->createForm(AjustementStockType::class, $ajustement);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $nouveauStock = $this->stockService->ajuster($product, (int) $ajustement->delta, (string) $ajustement->motif);
                $this->addFlash('success', sprintf('Stock de « %s » ajusté : %d unité(s) en stock.', $product->getName(), $nouveauStock));

                return $this->redirect($this->container->get(AdminUrlGeneratorInterface::class)
                    ->setController(self::class)->setAction(Action::DETAIL)->setEntityId($product->getId()->toRfc4122())->generateUrl());
            } catch (StockInsuffisantException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/produit/ajuster_stock.html.twig', [
            'produit' => $product,
            'formulaire' => $formulaire,
        ], new Response(status: $formulaire->isSubmitted() && !$formulaire->isValid() ? 422 : 200));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(BooleanFilter::new('active', 'Actif'))
            ->add(NumericFilter::new('stock', 'Stock'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->onlyOnDetail();

        // Vignette Liip « product_thumb » en liste et en fiche (jamais de formulaire).
        yield Field::new('imageFilename', 'Image')
            ->setTemplatePath('admin/champ/miniature.html.twig')
            ->hideOnForm();

        yield TextField::new('name', 'Nom');
        yield AssociationField::new('category', 'Catégorie');

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        // Saisie « 19,99 » → 1999 centimes ; l'entité reste en int.
        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setFormTypeOption('input', 'integer');

        // Stock saisi à la création seulement : ensuite, uniquement via « Ajuster le stock » (dev-symfony).
        yield IntegerField::new('stock', 'Stock')
            ->hideWhenUpdating();

        yield BooleanField::new('active', 'Actif');

        // Upload Vich : jamais l'ImageField d'EasyAdmin en formulaire (contournerait Vich et la validation).
        yield Field::new('imageFile', 'Image (JPEG, PNG ou WebP, 2 Mo max)')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'allow_delete' => false,
                'download_uri' => false,
            ])
            ->setRequired(false)
            ->onlyOnForms();

        yield DateTimeField::new('createdAt', 'Créé le')->hideOnForm();
        yield DateTimeField::new('updatedAt', 'Modifié le')->hideOnForm()->hideOnIndex();
    }
}
