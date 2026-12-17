<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Enum\OriginePaiement;
use App\Exception\PaiementImpossibleException;
use App\Exception\TransitionImpossibleException;
use App\Form\Admin\ConfirmationType;
use App\Service\Admin\CommandeAdminService;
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
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes en lecture seule : aucune création, modification ni suppression.
 *
 * Le statut est affiché, jamais éditable : les transitions passent par le workflow `order_process`
 * (points d'extension dev-symfony, ADR 0005 décisions 15 et 16).
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['customerEmail', 'paymentReference'])
            ->setPaginatorPageSize(30);
    }

    private const LIBELLES_TRANSITIONS = [
        'ship' => ['titre' => 'Expédier la commande', 'avertissement' => 'La commande passera à l\'état « expédiée ». Cette action est irréversible.'],
        'cancel' => ['titre' => 'Annuler la commande', 'avertissement' => 'La commande passera à l\'état « annulée ». Cette action est irréversible.'],
        'refund' => ['titre' => 'Rembourser la commande', 'avertissement' => 'La commande passera à l\'état « remboursée ». Le stock n\'est pas remis en rayon automatiquement. Cette action est irréversible.'],
    ];

    public function __construct(
        private readonly CommandeAdminService $commandeAdminService,
    ) {
    }

    /** Jointure sur le client : évite une requête par ligne pour afficher son email. */
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.user', 'client_liste')
            ->addSelect('client_liste');
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        // Transitions (pages de confirmation, ADR 0005 décision 15) : affichées seulement si le workflow les permet.
        foreach (self::LIBELLES_TRANSITIONS as $transition => $libelles) {
            $action = Action::new('transition_'.$transition, $libelles['titre'])
                ->linkToRoute('admin_order_transition', static fn (Order $commande): array => [
                    'id' => $commande->getId()->toRfc4122(),
                    'transition' => $transition,
                ])
                ->displayIf(fn (Order $commande): bool => $this->commandeAdminService->peutAppliquer($commande, $transition));

            $actions->add(Crud::PAGE_DETAIL, $action);
        }

        // Paiement manuel (ADR 0005 décision 16).
        $paiementManuel = Action::new('paiement_manuel', 'Marquer comme payée')
            ->linkToRoute('admin_order_paiement_manuel', static fn (Order $commande): array => ['id' => $commande->getId()->toRfc4122()])
            ->displayIf(static fn (Order $commande): bool => OrderStatus::PendingPayment === $commande->getStatus());

        return $actions->add(Crud::PAGE_DETAIL, $paiementManuel);
    }

    /** Confirmation (GET sans effet) puis application (POST, jeton CSRF) d'une transition d'administration. */
    #[AdminRoute('/{id}/transition/{transition}', name: 'transition', options: ['requirements' => ['id' => Requirement::UUID, 'transition' => 'ship|cancel|refund']])]
    public function transition(Request $request, Order $order, string $transition): Response
    {
        $formulaire = $this->createForm(ConfirmationType::class);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $this->commandeAdminService->appliquer($order, $transition);
                $this->addFlash('success', 'La transition a été appliquée.');
            } catch (TransitionImpossibleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }

            return $this->redirigerVersFiche($order, Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/commande/confirmation.html.twig', [
            'commande' => $order,
            'formulaire' => $formulaire,
            'titre' => self::LIBELLES_TRANSITIONS[$transition]['titre'],
            'avertissement' => self::LIBELLES_TRANSITIONS[$transition]['avertissement'],
            'avertissement_simule' => 'ship' === $transition && OriginePaiement::Simule === OriginePaiement::depuisReference($order->getPaymentReference()),
        ], new Response(status: $formulaire->isSubmitted() ? 422 : 200));
    }

    /** Paiement constaté hors passerelle : délègue à PaiementService via CommandeAdminService. */
    #[AdminRoute('/{id}/paiement-manuel', name: 'paiement_manuel', options: ['requirements' => ['id' => Requirement::UUID]])]
    public function paiementManuel(Request $request, Order $order): Response
    {
        $formulaire = $this->createForm(ConfirmationType::class);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $this->commandeAdminService->marquerPayee($order);
                $this->addFlash('success', 'La commande a été marquée comme payée.');
            } catch (PaiementImpossibleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }

            return $this->redirigerVersFiche($order, Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/commande/confirmation.html.twig', [
            'commande' => $order,
            'formulaire' => $formulaire,
            'titre' => 'Marquer la commande comme payée',
            'avertissement' => 'À utiliser seulement si l\'encaissement a été constaté hors passerelle. Le stock sera décrémenté et l\'email de confirmation envoyé au client.',
        ], new Response(status: $formulaire->isSubmitted() ? 422 : 200));
    }

    private function redirigerVersFiche(Order $commande, int $statut): Response
    {
        return $this->redirect(
            $this->container->get(AdminUrlGeneratorInterface::class)
                ->setController(self::class)
                ->setAction(Action::DETAIL)
                ->setEntityId($commande->getId()->toRfc4122())
                ->generateUrl(),
            $statut,
        );
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(OrderStatus::cases()))
            ->add(DateTimeFilter::new('createdAt', 'Date de commande'))
            ->add(TextFilter::new('paymentReference', 'Référence de paiement'))
            ->add(TextFilter::new('customerEmail', 'E-mail de la commande'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->onlyOnDetail();

        // Référence courte lisible (fin de l'UUIDv7, la partie variable) ; l'identifiant complet est sur la fiche.
        yield TextField::new('id', 'Référence')
            ->formatValue(static fn (mixed $valeur, Order $commande): string => 'CMD-'.strtoupper(substr(str_replace('-', '', $commande->getId()->toRfc4122()), -8)))
            ->onlyOnIndex();

        yield DateTimeField::new('createdAt', 'Commandée le');

        // Affichage seul : jamais de champ de formulaire pour le statut (badge sémantique avec libellé).
        yield Field::new('status', 'Statut')
            ->setTemplatePath('admin/champ/statut_commande.html.twig');

        // Compte actuel : peut évoluer ; à ne pas confondre avec les copies archivées sur la commande.
        yield Field::new('user', 'Compte client (actuel)')
            ->setTemplatePath('admin/champ/client.html.twig');

        // Copie figée à la commande, jamais modifiable.
        yield TextField::new('customerEmail', 'E-mail saisi à la commande (archive)')
            ->setHelp('Copie figée au moment de la commande ; ne suit pas les changements du compte.')
            ->onlyOnDetail();

        yield MoneyField::new('totalInCents', 'Total TTC')
            ->setCurrency('EUR')
            ->setStoredAsCents(true);

        // Référence et origine du paiement (badge Simulé / Manuel / Démo / Passerelle, non stocké).
        yield Field::new('paymentReference', 'Paiement')
            ->setTemplatePath('admin/champ/origine_paiement.html.twig');

        yield DateTimeField::new('paidAt', 'Payée le')->onlyOnDetail();

        yield Field::new('shippingAddress', 'Adresse de livraison')
            ->setTemplatePath('admin/champ/adresse.html.twig')
            ->onlyOnDetail();

        yield Field::new('items', 'Lignes de commande')
            ->setTemplatePath('admin/champ/lignes_commande.html.twig')
            ->onlyOnDetail();

        yield DateTimeField::new('updatedAt', 'Dernière mise à jour')->onlyOnDetail();

        // Actions métier réellement permises par le workflow dans l'état courant (aucune si le statut est final).
        yield Field::new('actionsPossibles', 'Actions possibles')
            ->setVirtual(true)
            ->setTemplatePath('admin/champ/actions_commande.html.twig')
            ->formatValue(fn (mixed $valeur, Order $commande): array => $this->actionsPossibles($commande))
            ->onlyOnDetail();
    }

    /** @return list<array{titre: string, url: string}> */
    private function actionsPossibles(Order $commande): array
    {
        $actions = [];
        foreach (self::LIBELLES_TRANSITIONS as $transition => $libelles) {
            if ($this->commandeAdminService->peutAppliquer($commande, $transition)) {
                $actions[] = [
                    'titre' => $libelles['titre'],
                    'url' => $this->generateUrl('admin_order_transition', ['id' => $commande->getId()->toRfc4122(), 'transition' => $transition]),
                ];
            }
        }
        if (OrderStatus::PendingPayment === $commande->getStatus()) {
            $actions[] = [
                'titre' => 'Marquer comme payée',
                'url' => $this->generateUrl('admin_order_paiement_manuel', ['id' => $commande->getId()->toRfc4122()]),
            ];
        }

        return $actions;
    }
}
