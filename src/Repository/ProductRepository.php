<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs, du plus récent au plus ancien, paginés, éventuellement filtrés par catégorie.
     *
     * @return Paginator<Product>
     */
    public function paginerActifs(int $page, int $parPage, ?Category $categorie = null): Paginator
    {
        $qb = $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $parPage)
            ->setMaxResults($parPage);

        if (null !== $categorie) {
            $qb->andWhere('p.category = :categorie')->setParameter('categorie', $categorie->getId(), 'uuid');
        }

        return new Paginator($qb, false);
    }

    /** Un produit actif par identifiant, ou null (produit inconnu, inactif ou UUID invalide). */
    public function trouverActifParId(string $id): ?Product
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->andWhere('p.id = :id')
            ->setParameter('id', Uuid::fromString($id), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function creerQueryBuilderActifs(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.category', 'c')
            ->where('p.active = true');
    }
}
