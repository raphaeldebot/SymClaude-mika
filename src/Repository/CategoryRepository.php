<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\ApercuCollection;
use App\Entity\Category;
use App\Entity\Product;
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
     * Collections = catégories ayant au moins un produit actif, triées par nom, avec le nombre de
     * produits actifs et l'image du produit actif le plus récent (deux requêtes, pas de N + 1).
     *
     * @return list<ApercuCollection>
     */
    public function listerCollections(): array
    {
        /** @var list<array{0: Category, nombre: int|string}> $lignes */
        $lignes = $this->getEntityManager()->createQuery(
            'SELECT c, COUNT(p.id) AS nombre FROM '.Category::class.' c JOIN c.products p WITH p.active = true GROUP BY c.id ORDER BY c.name ASC',
        )->getResult();

        if ([] === $lignes) {
            return [];
        }

        /** @var list<array{category_id: string, image_filename: string}> $images */
        $images = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT category_id, image_filename FROM ('
            .'SELECT category_id, image_filename, ROW_NUMBER() OVER (PARTITION BY category_id ORDER BY created_at DESC, id DESC) AS rang '
            .'FROM product WHERE is_active = 1 AND image_filename IS NOT NULL'
            .') t WHERE rang = 1',
        );
        $imagesParCategorie = [];
        foreach ($images as $ligne) {
            $imagesParCategorie[Uuid::fromBinary($ligne['category_id'])->toRfc4122()] = $ligne['image_filename'];
        }

        return array_map(
            static fn (array $ligne): ApercuCollection => new ApercuCollection(
                $ligne[0],
                (int) $ligne['nombre'],
                $imagesParCategorie[$ligne[0]->getId()->toRfc4122()] ?? null,
            ),
            $lignes,
        );
    }

    /**
     * Catégories ayant au moins un produit actif (liens de collections de l'en-tête et du pied), triées par nom.
     * Une seule requête, sans comptage ni image.
     *
     * @return list<array{name: string, slug: string}>
     */
    public function listerPourNavigation(): array
    {
        /** @var list<array{name: string, slug: string}> $lignes */
        $lignes = $this->getEntityManager()->createQuery(
            'SELECT c.name AS name, c.slug AS slug FROM '.Category::class.' c '
            .'WHERE EXISTS (SELECT 1 FROM '.Product::class.' p WHERE p.category = c AND p.active = true) ORDER BY c.name ASC',
        )->getArrayResult();

        return $lignes;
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
