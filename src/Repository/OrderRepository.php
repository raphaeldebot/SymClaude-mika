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

    /** Nombre de commandes dans un statut donné. */
    public function compterParStatut(OrderStatus $statut): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.status = :statut')
            ->setParameter('statut', $statut)
            ->getQuery()
            ->getSingleScalarResult();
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

    /**
     * Nombre de commandes par client en une seule requête (liste des utilisateurs du back-office).
     *
     * @return array<string, int> nombre de commandes indexé par identifiant d'utilisateur (RFC 4122)
     */
    public function compterParClient(): array
    {
        /** @var list<array{id: string, total: int|string}> $lignes */
        $lignes = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT user_id AS id, COUNT(*) AS total FROM customer_order GROUP BY user_id',
        );

        $comptes = [];
        foreach ($lignes as $ligne) {
            $comptes[Uuid::fromBinary($ligne['id'])->toRfc4122()] = (int) $ligne['total'];
        }

        return $comptes;
    }
}
