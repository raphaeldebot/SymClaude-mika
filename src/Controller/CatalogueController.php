<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogueController extends AbstractController
{
    private const PRODUITS_PAR_PAGE = 9;
    private const NOUVEAUTES_ACCUEIL = 4;

    public function __construct(
        private readonly ProductRepository $produits,
        private readonly CategoryRepository $categories,
    ) {
    }

    #[Route('/', name: 'app_accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->render('accueil/index.html.twig', [
            'collections' => $this->categories->listerCollections(),
            'nouveautes' => $this->produits->derniersActifs(self::NOUVEAUTES_ACCUEIL),
        ]);
    }

    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function liste(#[MapQueryString] CatalogueQuery $requete = new CatalogueQuery()): Response
    {
        return $this->afficherListe($requete, null);
    }

    #[Route('/catalogue/categorie/{slug}', name: 'app_catalogue_categorie', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function parCategorie(
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $categorie,
        #[MapQueryString] CatalogueQuery $requete = new CatalogueQuery(),
    ): Response {
        return $this->afficherListe($requete, $categorie);
    }

    #[Route('/produit/{id}', name: 'app_produit', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function detail(#[MapEntity(expr: 'repository.trouverActifParId(id)')] Product $produit): Response
    {
        return $this->render('catalogue/detail.html.twig', ['produit' => $produit]);
    }

    private function afficherListe(CatalogueQuery $requete, ?Category $categorie): Response
    {
        $page = $this->produits->paginerActifs($requete->page, self::PRODUITS_PAR_PAGE, $categorie, $requete->tri, $requete->enStock);

        return $this->render('catalogue/liste.html.twig', [
            'produits' => $page,
            'categorie' => $categorie,
            'collections' => $this->categories->listerCollections(),
            'requete' => $requete,
            'pageCourante' => $requete->page,
            'nbPages' => max(1, (int) ceil(\count($page) / self::PRODUITS_PAR_PAGE)),
        ]);
    }
}
