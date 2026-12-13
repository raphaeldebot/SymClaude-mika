<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\TriCatalogue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    private const MOTS_RECHERCHE_MAX = 6;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs, paginés, éventuellement filtrés par catégorie et par disponibilité.
     * Le tri est fixé par l'enum (liste blanche) : aucune entrée utilisateur n'entre dans le DQL.
     * La recherche libre passe uniquement par des paramètres liés (voir appliquerRecherche()).
     *
     * @return Paginator<Product>
     */
    public function paginerActifs(
        int $page,
        int $parPage,
        ?Category $categorie = null,
        TriCatalogue $tri = TriCatalogue::Nouveautes,
        bool $enStockSeulement = false,
        ?string $recherche = null,
        ?int $prixMinEnCentimes = null,
        ?int $prixMaxEnCentimes = null,
    ): Paginator {
        $qb = $this->creerQueryBuilderActifs()->addSelect('c');

        match ($tri) {
            TriCatalogue::Nouveautes => $qb->orderBy('p.createdAt', 'DESC'),
            TriCatalogue::PrixCroissant => $qb->orderBy('p.priceInCents', 'ASC')->addOrderBy('p.createdAt', 'DESC'),
            TriCatalogue::PrixDecroissant => $qb->orderBy('p.priceInCents', 'DESC')->addOrderBy('p.createdAt', 'DESC'),
            TriCatalogue::Nom => $qb->orderBy('p.name', 'ASC'),
        };
        // Départage final : pagination stable.
        $qb->addOrderBy('p.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $parPage)
            ->setMaxResults($parPage);

        if (null !== $categorie) {
            $qb->andWhere('p.category = :categorie')->setParameter('categorie', $categorie->getId(), 'uuid');
        }
        if ($enStockSeulement) {
            $qb->andWhere('p.stock > 0');
        }
        // Tranche de prix en centimes, bornes incluses, toujours en paramètres liés.
        if (null !== $prixMinEnCentimes) {
            $qb->andWhere('p.priceInCents >= :prixMin')->setParameter('prixMin', $prixMinEnCentimes);
        }
        if (null !== $prixMaxEnCentimes) {
            $qb->andWhere('p.priceInCents <= :prixMax')->setParameter('prixMax', $prixMaxEnCentimes);
        }
        $this->appliquerRecherche($qb, $recherche);

        return new Paginator($qb, false);
    }

    /**
     * Les produits actifs les plus récents (nouveautés de l'accueil).
     *
     * @return list<Product>
     */
    public function derniersActifs(int $nombre): array
    {
        /** @var list<Product> $produits */
        $produits = $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(max(1, $nombre))
            ->getQuery()
            ->getResult();

        return $produits;
    }

    /**
     * Suggestions pour la fiche d'un produit : autres produits actifs de la même catégorie,
     * en stock d'abord puis du plus récent au plus ancien (ordre déterministe), en une seule requête.
     *
     * @return list<Product>
     */
    public function suggerer(Product $produit, int $limite = 4): array
    {
        $categorie = $produit->getCategory();
        if (null === $categorie) {
            return [];
        }

        /** @var list<Product> $produits */
        $produits = $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->andWhere('p.category = :categorie')
            ->andWhere('p.id <> :courant')
            ->setParameter('categorie', $categorie->getId(), 'uuid')
            ->setParameter('courant', $produit->getId(), 'uuid')
            ->addSelect('CASE WHEN p.stock > 0 THEN 0 ELSE 1 END AS HIDDEN rupture')
            ->orderBy('rupture', 'ASC')
            ->addOrderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(max(1, $limite))
            ->getQuery()
            ->getResult();

        return $produits;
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

    /**
     * Produits actifs parmi les identifiants donnés (UUID RFC 4122 valides), en une seule requête.
     *
     * @param list<string> $ids
     *
     * @return list<Product>
     */
    public function trouverActifsParIds(array $ids): array
    {
        $uuids = [];
        foreach ($ids as $id) {
            if (Uuid::isValid($id)) {
                $uuids[] = Uuid::fromString($id)->toBinary();
            }
        }
        if ([] === $uuids) {
            return [];
        }

        return $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $uuids, ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();
    }

    /**
     * Décrémente le stock de façon atomique : « UPDATE … WHERE stock >= :q ».
     * Jamais de lecture puis écriture (mise à jour perdue) ; renvoie false si le stock est insuffisant.
     */
    public function decrementerStock(Uuid $id, int $quantite): bool
    {
        $lignesAffectees = $this->getEntityManager()->createQuery(
            'UPDATE '.Product::class.' p SET p.stock = p.stock - :quantite WHERE p.id = :id AND p.stock >= :quantite',
        )
            ->setParameter('quantite', $quantite)
            ->setParameter('id', $id, 'uuid')
            ->execute();

        return 1 === $lignesAffectees;
    }

    /**
     * Incrémente le stock de façon atomique : « UPDATE … SET stock = stock + :q » avec une quantité strictement positive
     * (jamais d'arithmétique négative sur la colonne UNSIGNED, voir ADR 0005).
     */
    public function augmenterStock(Uuid $id, int $quantite): bool
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être strictement positive.');
        }

        $lignesAffectees = $this->getEntityManager()->createQuery(
            'UPDATE '.Product::class.' p SET p.stock = p.stock + :quantite WHERE p.id = :id',
        )
            ->setParameter('quantite', $quantite)
            ->setParameter('id', $id, 'uuid')
            ->execute();

        return 1 === $lignesAffectees;
    }

    /** Nombre de produits en rupture (stock à 0), actifs ou non. */
    public function compterEnRupture(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Nombre de produits actifs dont le stock est inférieur ou égal au seuil. */
    public function compterActifsStockFaible(int $seuil): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.active = true')
            ->andWhere('p.stock <= :seuil')
            ->setParameter('seuil', $seuil)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Recherche par mots (ET entre les mots, OU entre nom et description) : « LIKE :mot ESCAPE '!' ».
     * Les jokers saisis par l'utilisateur (% et _) et le caractère d'échappement sont neutralisés ;
     * la valeur est toujours un paramètre lié. Au plus MOTS_RECHERCHE_MAX mots sont pris en compte.
     */
    private function appliquerRecherche(QueryBuilder $qb, ?string $recherche): void
    {
        $recherche = null === $recherche ? '' : trim($recherche);
        if ('' === $recherche) {
            return;
        }

        $mots = preg_split('/\s+/u', $recherche, -1, \PREG_SPLIT_NO_EMPTY);
        foreach (\array_slice(false === $mots ? [] : $mots, 0, self::MOTS_RECHERCHE_MAX) as $i => $mot) {
            $qb->andWhere(\sprintf("(p.name LIKE :mot%1\$d ESCAPE '!' OR p.description LIKE :mot%1\$d ESCAPE '!')", $i))
                ->setParameter('mot'.$i, '%'.strtr($mot, ['!' => '!!', '%' => '!%', '_' => '!_']).'%');
        }
    }

    private function creerQueryBuilderActifs(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.category', 'c')
            ->where('p.active = true');
    }
}
