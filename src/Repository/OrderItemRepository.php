<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OrderItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<OrderItem>
 */
class OrderItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderItem::class);
    }

    /** Vrai si au moins une ligne de commande référence encore ce produit. */
    public function existePourProduit(Uuid $produitId): bool
    {
        return null !== $this->createQueryBuilder('i')
            ->select('i.id')
            ->where('IDENTITY(i.product) = :produit')
            ->setParameter('produit', $produitId, 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Identifiants (RFC 4122) des produits référencés par au moins une ligne de commande, en une seule requête
     * (affichage des actions de suppression dans la liste du back-office).
     *
     * @return array<string, true>
     */
    public function identifiantsProduitsCommandes(): array
    {
        /** @var list<string> $identifiants */
        $identifiants = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT product_id FROM order_item WHERE product_id IS NOT NULL',
        );

        $ensemble = [];
        foreach ($identifiants as $identifiant) {
            $ensemble[Uuid::fromBinary($identifiant)->toRfc4122()] = true;
        }

        return $ensemble;
    }
}
