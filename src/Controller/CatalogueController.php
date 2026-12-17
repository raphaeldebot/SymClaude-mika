<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\CleLimiteur;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogueController extends AbstractController
{
    private const NOUVEAUTES_ACCUEIL = 4;
    private const SUGGESTIONS_FICHE = 4;

    public function __construct(
        private readonly ProductRepository $produits,
        private readonly CategoryRepository $categories,
        private readonly RateLimiterFactoryInterface $rechercheLimiter,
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
    public function liste(Request $http, #[MapQueryString] CatalogueQuery $requete = new CatalogueQuery()): Response
    {
        $this->limiterRecherche($http, $requete);

        return $this->afficherListe($requete, null);
    }

    #[Route('/catalogue/categorie/{slug}', name: 'app_catalogue_categorie', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function parCategorie(
        Request $http,
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $categorie,
        #[MapQueryString] CatalogueQuery $requete = new CatalogueQuery(),
    ): Response {
        $this->limiterRecherche($http, $requete);

        return $this->afficherListe($requete, $categorie);
    }

    #[Route('/produit/{id}', name: 'app_produit', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function detail(#[MapEntity(expr: 'repository.trouverActifParId(id)')] Product $produit): Response
    {
        return $this->render('catalogue/detail.html.twig', [
            'produit' => $produit,
            'suggestions' => $this->produits->suggerer($produit, self::SUGGESTIONS_FICHE),
        ]);
    }

    /**
     * Plafonne la recherche textuelle par IP (jamais les listes sans « q ») : 429 rendu par la page d'erreur
     * autonome (error429), avec Retry-After et sans détail interne.
     */
    private function limiterRecherche(Request $http, CatalogueQuery $requete): void
    {
        if (null === $requete->q) {
            return;
        }

        $limite = $this->rechercheLimiter->create(CleLimiteur::depuisIp($http->getClientIp()))->consume();
        if ($limite->isAccepted()) {
            return;
        }

        $delai = max(1, $limite->getRetryAfter()->getTimestamp() - time());

        throw new TooManyRequestsHttpException($delai, 'Trop de recherches.');
    }

    private function afficherListe(CatalogueQuery $requete, ?Category $categorie): Response
    {
        // La lecture des produits (filtres, tri, pagination) est faite par le composant Live CatalogueProduits,
        // à partir de la requête déjà validée ici (404 sur URL falsifiée, rendu serveur complet sans JavaScript).
        return $this->render('catalogue/liste.html.twig', [
            'categorie' => $categorie,
            'collections' => $this->categories->listerCollections(),
            'requete' => $requete,
            'recherche' => $requete->q,
        ]);
    }
}
