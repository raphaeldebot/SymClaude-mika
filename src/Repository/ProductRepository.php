<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\CritereCatalogue;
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
    public function paginerActifs(CritereCatalogue $critere, int $parPage): Paginator
    {
        $qb = $this->creerQueryBuilderActifs()->addSelect('c');

        match ($critere->tri) {
            TriCatalogue::Nouveautes => $qb->orderBy('p.createdAt', 'DESC'),
            TriCatalogue::PrixCroissant => $qb->orderBy('p.priceInCents', 'ASC')->addOrderBy('p.createdAt', 'DESC'),
            TriCatalogue::PrixDecroissant => $qb->orderBy('p.priceInCents', 'DESC')->addOrderBy('p.createdAt', 'DESC'),
            TriCatalogue::Nom => $qb->orderBy('p.name', 'ASC'),
        };
        // Départage final : pagination stable.
        $qb->addOrderBy('p.id', 'DESC')
            ->setFirstResult(max(0, $critere->page - 1) * $parPage)
            ->setMaxResults($parPage);

        if (null !== $critere->categorie) {
            $qb->andWhere('p.category = :categorie')->setParameter('categorie', $critere->categorie->getId(), 'uuid');
        }
        if ($critere->enStock) {
            $qb->andWhere('p.stock > 0');
        }
        // Tranche de prix en centimes, bornes incluses, toujours en paramètres liés.
        if (null !== $critere->prixMinEnCentimes) {
            $qb->andWhere('p.priceInCents >= :prixMin')->setParameter('prixMin', $critere->prixMinEnCentimes);
        }
        if (null !== $critere->prixMaxEnCentimes) {
            $qb->andWhere('p.priceInCents <= :prixMax')->setParameter('prixMax', $critere->prixMaxEnCentimes);
        }
        $this->appliquerRecherche($qb, $critere->q);

        return new Paginator($qb, false);
    }

    /**
     * Prix minimum et maximum (centimes) des produits actifs, de la catégorie si elle est donnée, en une requête ;
     * null s'il n'y a aucun produit actif.
     *
     * @return array{min: int, max: int}|null
     */
    public function bornesPrix(?Category $categorie = null): ?array
    {
        $qb = $this->creerQueryBuilderActifs()->select('MIN(p.priceInCents) AS prixMin', 'MAX(p.priceInCents) AS prixMax');
        if (null !== $categorie) {
            $qb->andWhere('p.category = :categorie')->setParameter('categorie', $categorie->getId(), 'uuid');
        }

        /** @var array{prixMin: int|string|null, prixMax: int|string|null} $ligne */
        $ligne = $qb->getQuery()->getSingleResult();
        if (null === $ligne['prixMin'] || null === $ligne['prixMax']) {
            return null;
        }

        return ['min' => (int) $ligne['prixMin'], 'max' => (int) $ligne['prixMax']];
    }

    /**
     * Suggestions de la recherche de l'en-tête : produits actifs dont le nom ou celui de la catégorie contient chaque mot
     * saisi (ET entre les mots) ; ceux dont le nom commence par la saisie d'abord, puis par nom.
     * Une seule requête (catégorie chargée par jointure), bornée par $limite ; la saisie est toujours un paramètre lié.
     * Accents et casse : assurés par la collation des colonnes (utf8mb4_uca1400_ai_ci, voir CollationRechercheTest).
     *
     * @return list<Product>
     */
    public function suggererParNom(string $q, int $limite): array
    {
        $q = trim($q);
        $mots = preg_split('/\s+/u', $q, -1, \PREG_SPLIT_NO_EMPTY);
        if (false === $mots || [] === $mots) {
            return [];
        }

        $qb = $this->creerQueryBuilderActifs()
            ->addSelect('c')
            ->addSelect("CASE WHEN p.name LIKE :debut ESCAPE '!' THEN 0 ELSE 1 END AS HIDDEN rang")
            ->setParameter('debut', self::echapperLike($q).'%')
            ->orderBy('rang', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setMaxResults(max(1, $limite));
        foreach (\array_slice($mots, 0, self::MOTS_RECHERCHE_MAX) as $i => $mot) {
            $qb->andWhere(\sprintf("(p.name LIKE :mot%1\$d ESCAPE '!' OR c.name LIKE :mot%1\$d ESCAPE '!')", $i))
                ->setParameter('mot'.$i, '%'.self::echapperLike($mot).'%');
        }

        /** @var list<Product> $produits */
        $produits = $qb->getQuery()->getResult();

        return $produits;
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

    /**
     * Indicateurs de stock en une requête (ADR 0007, § 7) : total, actifs, ruptures (actifs à stock 0)
     * et stock faible (actifs avec 1 <= stock <= seuil, ruptures exclues).
     *
     * @return array{total: int, actifs: int, ruptures: int, faibles: int}
     */
    public function indicateursStock(int $seuil): array
    {
        /** @var array{total: int|string|null, actifs: int|string|null, ruptures: int|string|null, faibles: int|string|null} $ligne */
        $ligne = $this->createQueryBuilder('p')
            ->select(
                'COUNT(p.id) AS total',
                'SUM(CASE WHEN p.active = true THEN 1 ELSE 0 END) AS actifs',
                'SUM(CASE WHEN p.active = true AND p.stock = 0 THEN 1 ELSE 0 END) AS ruptures',
                'SUM(CASE WHEN p.active = true AND p.stock >= 1 AND p.stock <= :seuil THEN 1 ELSE 0 END) AS faibles',
            )
            ->setParameter('seuil', $seuil)
            ->getQuery()
            ->getSingleResult();

        return [
            'total' => (int) $ligne['total'],
            'actifs' => (int) $ligne['actifs'],
            'ruptures' => (int) $ligne['ruptures'],
            'faibles' => (int) $ligne['faibles'],
        ];
    }

    /**
     * Produits actifs en rupture ou à stock faible (stock <= seuil), du plus bas au plus haut puis par nom.
     *
     * @return list<array{id: Uuid, nom: string, categorie: string, stock: int}>
     */
    public function aReapprovisionner(int $seuil, int $limite): array
    {
        /** @var list<array{id: Uuid, nom: string, categorie: string, stock: int}> $lignes */
        $lignes = $this->createQueryBuilder('p')
            ->select('p.id AS id', 'p.name AS nom', 'c.name AS categorie', 'p.stock AS stock')
            ->join('p.category', 'c')
            ->where('p.active = true')
            ->andWhere('p.stock <= :seuil')
            ->setParameter('seuil', $seuil)
            ->orderBy('p.stock', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();

        return $lignes;
    }

    /**
     * Nombre de produits actifs par catégorie (les catégories sans produit actif sont absentes).
     *
     * @return list<array{categorie: string, produits: int}>
     */
    public function compterActifsParCategorie(): array
    {
        /** @var list<array{categorie: string, produits: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('p')
            ->select('c.name AS categorie', 'COUNT(p.id) AS produits')
            ->join('p.category', 'c')
            ->where('p.active = true')
            ->groupBy('c.id', 'c.name')
            ->orderBy('produits', 'DESC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $l): array => ['categorie' => $l['categorie'], 'produits' => (int) $l['produits']],
            $lignes,
        );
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
                ->setParameter('mot'.$i, '%'.self::echapperLike($mot).'%');
        }
    }

    /** Neutralise les jokers LIKE (% et _) et le caractère d'échappement (!) d'une saisie ; à utiliser avec ESCAPE '!'. */
    public static function echapperLike(string $texte): string
    {
        return strtr($texte, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    private function creerQueryBuilderActifs(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.category', 'c')
            ->where('p.active = true');
    }
}
