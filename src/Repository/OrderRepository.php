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

    /**
     * Nombre et montant (centimes) des commandes par statut, en une requête. Les statuts absents n'apparaissent pas.
     *
     * @return array<string, array{nombre: int, montant: int}> indexé par valeur de statut
     */
    public function syntheseParStatut(): array
    {
        /** @var list<array{statut: OrderStatus|string, nombre: int|string, montant: int|string|null}> $lignes */
        $lignes = $this->createQueryBuilder('o')
            ->select('o.status AS statut', 'COUNT(o.id) AS nombre', 'SUM(o.totalInCents) AS montant')
            ->groupBy('o.status')
            ->getQuery()
            ->getResult();

        $synthese = [];
        foreach ($lignes as $ligne) {
            $statut = $ligne['statut'] instanceof OrderStatus ? $ligne['statut'] : OrderStatus::from($ligne['statut']);
            $synthese[$statut->value] = ['nombre' => (int) $ligne['nombre'], 'montant' => (int) $ligne['montant']];
        }

        return $synthese;
    }

    /**
     * Ventes simulées (commandes payées et expédiées) par jour depuis une date, datées par paid_at
     * (created_at à défaut), dans le fuseau de l'application (les DATETIME y sont écrits). Les jours sans vente sont absents.
     *
     * @return array<string, array{commandes: int, montant: int}> indexé par jour « Y-m-d »
     */
    public function ventesParJour(\DateTimeImmutable $depuis): array
    {
        /** @var list<array{jour: string, commandes: int|string, montant: int|string}> $lignes */
        $lignes = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT DATE(COALESCE(paid_at, created_at)) AS jour, COUNT(*) AS commandes, SUM(total_in_cents) AS montant
             FROM customer_order
             WHERE status IN (:paid, :shipped) AND COALESCE(paid_at, created_at) >= :depuis
             GROUP BY jour
             ORDER BY jour',
            [
                'paid' => OrderStatus::Paid->value,
                'shipped' => OrderStatus::Shipped->value,
                'depuis' => $depuis->format('Y-m-d H:i:s'),
            ],
        );

        $ventes = [];
        foreach ($lignes as $ligne) {
            $ventes[$ligne['jour']] = ['commandes' => (int) $ligne['commandes'], 'montant' => (int) $ligne['montant']];
        }

        return $ventes;
    }

    /**
     * Dernières commandes (client joint, une seule requête), les plus récentes d'abord.
     *
     * @return list<array{id: Uuid, statut: OrderStatus, total: int, creeeLe: \DateTimeImmutable, email: string, prenom: string, nom: string}>
     */
    public function dernieres(int $nombre): array
    {
        /** @var list<array{id: Uuid, statut: OrderStatus|string, total: int, creeeLe: \DateTimeImmutable, email: string, prenom: string, nom: string}> $lignes */
        $lignes = $this->createQueryBuilder('o')
            ->select('o.id AS id', 'o.status AS statut', 'o.totalInCents AS total', 'o.createdAt AS creeeLe', 'o.customerEmail AS email', 'u.firstName AS prenom', 'u.lastName AS nom')
            ->join('o.user', 'u')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($nombre)
            ->getQuery()
            ->getResult();

        return array_map(static function (array $l): array {
            $l['statut'] = $l['statut'] instanceof OrderStatus ? $l['statut'] : OrderStatus::from($l['statut']);

            return $l;
        }, $lignes);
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
