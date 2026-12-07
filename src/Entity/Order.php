<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Commande. La table s'appelle « customer_order » car ORDER est un mot réservé SQL.
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\Index(name: 'IDX_order_user_created', columns: ['user_id', 'created_at'])]
#[ORM\Index(name: 'IDX_order_status', columns: ['status'])]
#[ORM\UniqueConstraint(name: 'UNIQ_order_payment_reference', columns: ['payment_reference'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    /** Marking du workflow « order_process » : à modifier uniquement via le workflow. */
    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    /** Copie de l'email du client au moment de la commande. */
    #[ORM\Column(length: 180)]
    private string $customerEmail;

    /** Adresse de livraison copiée au moment de la commande (snapshot, jamais modifiée). */
    #[ORM\Embedded(class: PostalAddress::class, columnPrefix: 'shipping_')]
    private PostalAddress $shippingAddress;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $items;

    /** Total TTC en centimes ; invariant : somme des totaux de lignes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $totalInCents = 0;

    /** Référence de la transaction chez la passerelle (unique : une transaction ne paie qu'une commande). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $paymentReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, PostalAddress $shippingAddress)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->customerEmail = $user->getEmail();
        $this->shippingAddress = $shippingAddress;
        $this->items = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process » : ne jamais l'appeler ailleurs.
     *
     * @param array<string, mixed> $context
     */
    public function setStatus(OrderStatus $status, array $context = []): void
    {
        $this->status = $status;
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function getShippingAddress(): PostalAddress
    {
        return $this->shippingAddress;
    }

    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /**
     * Ajoute une ligne (snapshot du produit) et recalcule le total.
     *
     * @throws \LogicException si la commande n'est plus un panier, si la quantité est invalide ou si le produit est déjà présent
     */
    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Une ligne ne peut être ajoutée qu\'à une commande au statut « panier ».');
        }
        if ($quantity < 1) {
            throw new \LogicException('La quantité doit être supérieure ou égale à 1.');
        }
        foreach ($this->items as $existing) {
            if ($existing->getProduct() === $product) {
                throw new \LogicException('Ce produit figure déjà dans la commande.');
            }
        }

        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);
        $this->totalInCents += $item->getLineTotalInCents();

        return $item;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    /**
     * Enregistre la référence et la date du paiement, sans toucher au statut (la transition « pay » suit).
     *
     * @throws \LogicException si la commande n'est pas en attente de paiement, si la référence est invalide ou si un paiement est déjà enregistré
     */
    public function recordPayment(string $reference): void
    {
        if (OrderStatus::PendingPayment !== $this->status) {
            throw new \LogicException('Un paiement ne peut être enregistré que sur une commande « en attente de paiement ».');
        }
        if (null !== $this->paymentReference) {
            throw new \LogicException('Un paiement est déjà enregistré pour cette commande.');
        }
        $reference = trim($reference);
        if ('' === $reference || mb_strlen($reference) > 100) {
            throw new \LogicException('La référence de paiement doit comporter entre 1 et 100 caractères.');
        }

        $this->paymentReference = $reference;
        $this->paidAt = new \DateTimeImmutable();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
