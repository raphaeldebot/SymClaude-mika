<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Nombre de produits par catégorie en une seule requête (listes du back-office).
     *
     * @return array<string, int> nombre de produits indexé par identifiant de catégorie (RFC 4122)
     */
    public function compterProduitsParCategorie(): array
    {
        /** @var list<array{id: string, total: int|string}> $lignes */
        $lignes = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT category_id AS id, COUNT(*) AS total FROM product GROUP BY category_id',
        );

        $comptes = [];
        foreach ($lignes as $ligne) {
            $comptes[Uuid::fromBinary($ligne['id'])->toRfc4122()] = (int) $ligne['total'];
        }

        return $comptes;
    }
}
