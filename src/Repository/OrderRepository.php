<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes d'un client (plus récentes d'abord), paginées ; les paniers (statut « cart ») sont exclus.
     *
     * @return Paginator<Order>
     */
    public function paginerPourClient(User $client, int $page, int $parPage): Paginator
    {
        $qb = $this->createQueryBuilder('o')
            ->where('o.user = :client')
            ->andWhere('o.status != :panier')
            ->setParameter('client', $client->getId(), 'uuid')
            ->setParameter('panier', OrderStatus::Cart)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $parPage)
            ->setMaxResults($parPage);

        return new Paginator($qb, false);
    }

    /** Une commande avec ses lignes (une seule requête), ou null si l'identifiant est inconnu ou invalide. */
    public function trouverAvecLignes(string $id): ?Order
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->createQueryBuilder('o')
            ->addSelect('i')
            ->leftJoin('o.items', 'i')
            ->where('o.id = :id')
            ->setParameter('id', Uuid::fromString($id), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }
}
