<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\CatalogueQuery;
use App\Dto\CritereCatalogue;
use App\Dto\PageCatalogue;
use App\Entity\Category;
use App\Enum\TriCatalogue;
use App\Repository\CategoryRepository;
use App\Service\Catalogue\LectureCatalogue;
use App\Service\CleLimiteur;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Catalogue à filtres dynamiques (ADR 0007, lot 3) : tri, « en stock », prix, recherche et pagination appliqués
 * sans bouton, état reflété dans l'URL (`LiveProp(url: true)`, `replaceState`, mêmes noms de paramètres que le contrôleur).
 *
 * Valeurs des propriétés :
 *  - jamais de float : les prix saisis restent des chaînes, converties en centimes entiers par CatalogueQuery::convertirEnCentimes() ;
 *  - une saisie de prix invalide n'est jamais copiée dans `prixMin`/`prixMax` (donc jamais écrite dans l'URL) ;
 *  - toute valeur reçue du client est revalidée à chaque rendu (normaliser()) : repli sur une valeur sûre et message, jamais d'exception ;
 *  - la collection (`categorieSlug`) et `page` ne sont pas modifiables par le client (page : action `changerPage`).
 *
 * Le rendu initial vient du contrôleur (qui garde le 404 sur URL falsifiée) : sans JavaScript, la page reste un formulaire GET classique.
 */
#[AsLiveComponent('CatalogueProduits')]
final class CatalogueProduitsComponent
{
    use DefaultActionTrait;

    public const PAR_PAGE = 9;
    public const RECHERCHE_LONGUEUR_MAX = CatalogueQuery::RECHERCHE_LONGUEUR_MAX;
    private const PAGE_MAX = 10000;
    private const TRI_DEFAUT = 'nouveautes';

    /** Collection affichée (slug), fixée au rendu initial et signée : le client ne peut pas la modifier. */
    #[LiveProp]
    public ?string $categorieSlug = null;

    #[LiveProp(writable: true, url: true, onUpdated: 'revenirPageUne')]
    public string $q = '';

    #[LiveProp(writable: true, url: true, onUpdated: 'revenirPageUne')]
    public string $tri = self::TRI_DEFAUT;

    /** « 1 » (case cochée) ou null : la valeur de la case à cocher, telle que la lit Live. */
    #[LiveProp(writable: true, url: true, onUpdated: 'revenirPageUne')]
    public ?string $enStock = null;

    /** Prix minimum appliqué (euros, chaîne valide ou vide) : seule valeur écrite dans l'URL. */
    #[LiveProp(url: true)]
    public string $prixMin = '';

    #[LiveProp(url: true)]
    public string $prixMax = '';

    /** Saisies brutes des champs de prix (peuvent être invalides, n'apparaissent jamais dans l'URL). */
    #[LiveProp(writable: true, onUpdated: 'appliquerSaisiePrix')]
    public string $saisiePrixMin = '';

    #[LiveProp(writable: true, onUpdated: 'appliquerSaisiePrix')]
    public string $saisiePrixMax = '';

    #[LiveProp(url: true)]
    public int $page = 1;

    private ?Category $categorie = null;
    private bool $categorieChargee = false;
    /** @var array{min: int, max: int}|null|false false = pas encore lu */
    private array|null|false $bornes = false;
    private ?PageCatalogue $resultat = null;
    private ?string $avertissement = null;
    private bool $normalise = false;

    public function __construct(
        private readonly LectureCatalogue $lecture,
        private readonly CategoryRepository $categories,
        private readonly UrlGeneratorInterface $urls,
        private readonly RequestStack $requestStack,
        #[Autowire(service: 'limiter.recherche')]
        private readonly RateLimiterFactoryInterface $rechercheLimiter,
    ) {
    }

    /** Rendu initial : état validé par le contrôleur (CatalogueQuery) ; la collection est celle de la route. */
    public function mount(CatalogueQuery $requete, ?Category $categorie = null): void
    {
        $this->categorie = $categorie;
        $this->categorieChargee = true;
        $this->categorieSlug = $categorie?->getSlug();
        $this->q = $requete->q ?? '';
        $this->tri = $requete->tri->value;
        $this->enStock = $requete->enStock ? '1' : null;
        $this->prixMin = $this->saisiePrixMin = $requete->prixMin ?? '';
        $this->prixMax = $this->saisiePrixMax = $requete->prixMax ?? '';
        $this->page = $requete->page;
    }

    // ------------------------------------------------------------------ hooks et actions

    /** Toute modification d'un filtre ramène à la première page. */
    public function revenirPageUne(): void
    {
        $this->page = 1;
    }

    /**
     * Une saisie de prix valide (ou vide) est appliquée ; une saisie invalide, ou une fourchette inversée, laisse
     * le filtre précédent et l'URL inchangés (l'erreur s'affiche à côté du champ, voir erreurPrixMin()).
     */
    public function appliquerSaisiePrix(): void
    {
        $this->page = 1;

        $min = self::lirePrix($this->saisiePrixMin);
        $max = self::lirePrix($this->saisiePrixMax);
        $nouveauMin = $min['valide'] ? $min['texte'] : $this->prixMin;
        $nouveauMax = $max['valide'] ? $max['texte'] : $this->prixMax;

        $centimesMin = self::lirePrix($nouveauMin)['centimes'];
        $centimesMax = self::lirePrix($nouveauMax)['centimes'];
        if (null !== $centimesMin && null !== $centimesMax && $centimesMin > $centimesMax) {
            return;
        }

        $this->prixMin = $nouveauMin;
        $this->prixMax = $nouveauMax;
    }

    #[LiveAction]
    public function retirer(#[LiveArg] string $filtre): void
    {
        match ($filtre) {
            'q' => $this->q = '',
            'tri' => $this->tri = self::TRI_DEFAUT,
            'enStock' => $this->enStock = null,
            'prixMin' => $this->prixMin = $this->saisiePrixMin = '',
            'prixMax' => $this->prixMax = $this->saisiePrixMax = '',
            default => null,
        };
        $this->page = 1;
    }

    #[LiveAction]
    public function reinitialiser(): void
    {
        $this->q = '';
        $this->tri = self::TRI_DEFAUT;
        $this->enStock = null;
        $this->prixMin = $this->saisiePrixMin = '';
        $this->prixMax = $this->saisiePrixMax = '';
        $this->page = 1;
    }

    #[LiveAction]
    public function changerPage(#[LiveArg] int $page): void
    {
        $this->page = max(1, min($page, self::PAGE_MAX));
    }

    /** Revalide tout ce qui vient du client avant chaque rendu : la page ne reçoit que des valeurs sûres. */
    #[PreReRender]
    public function normaliser(): void
    {
        if ($this->normalise) {
            return;
        }
        $this->normalise = true;

        $q = mb_substr(trim($this->q), 0, self::RECHERCHE_LONGUEUR_MAX);
        if ($q !== $this->q) {
            $this->q = $q;
        }
        if (null === TriCatalogue::tryFrom($this->tri)) {
            $this->tri = self::TRI_DEFAUT;
            $this->avertissement = 'Un critère de tri n\'était pas valide : le tri par défaut est appliqué.';
        }
        if ('1' !== $this->enStock) {
            $this->enStock = null;
        }
        foreach (['prixMin', 'prixMax'] as $champ) {
            if (!self::lirePrix($this->{$champ})['valide']) {
                $this->{$champ} = '';
                $this->avertissement = 'Un prix n\'était pas valide : il a été ignoré.';
            }
        }
        if (null !== ($min = self::lirePrix($this->prixMin)['centimes']) && null !== ($max = self::lirePrix($this->prixMax)['centimes']) && $min > $max) {
            $this->prixMin = $this->prixMax = '';
            $this->avertissement = 'La fourchette de prix n\'était pas valide : elle a été ignorée.';
        }
        $this->page = max(1, min($this->page, self::PAGE_MAX));
    }

    // ------------------------------------------------------------------ données du gabarit

    public function getResultat(): PageCatalogue
    {
        if (null !== $this->resultat) {
            return $this->resultat;
        }

        $this->normaliser();

        // Le GET de la page est déjà plafonné par le contrôleur : seules les requêtes Live consomment un jeton.
        // Refus : aucune requête SQL, page vide et message (jamais de 429, Live afficherait une modale d'erreur).
        if ('' !== $this->q && $this->estRequeteLive() && !$this->rechercheAutorisee()) {
            $this->avertissement = 'Trop de recherches, patientez quelques secondes.';

            return $this->resultat = PageCatalogue::vide();
        }

        $resultat = $this->lecture->paginer($this->critere($this->page), self::PAR_PAGE);
        // Page au-delà de la dernière (filtre resserré) : on affiche la dernière page plutôt qu'une grille vide.
        if ($this->page > $resultat->nbPages) {
            $this->page = $resultat->nbPages;
            $resultat = $this->lecture->paginer($this->critere($this->page), self::PAR_PAGE);
        }

        return $this->resultat = $resultat;
    }

    public function getTotal(): int
    {
        return \count($this->getResultat()->produits);
    }

    public function getCategorie(): ?Category
    {
        if (!$this->categorieChargee) {
            $this->categorieChargee = true;
            if (null !== $this->categorieSlug) {
                $this->categorie = $this->categories->findOneBy(['slug' => $this->categorieSlug])
                    ?? throw new NotFoundHttpException('Collection introuvable.');
            }
        }

        return $this->categorie;
    }

    public function getAvertissement(): ?string
    {
        $this->getResultat();

        return $this->avertissement;
    }

    public function getTriActuel(): TriCatalogue
    {
        return TriCatalogue::tryFrom($this->tri) ?? TriCatalogue::Nouveautes;
    }

    public function estEnStock(): bool
    {
        return '1' === $this->enStock;
    }

    /** @return list<TriCatalogue> */
    public function getChoixTri(): array
    {
        return TriCatalogue::cases();
    }

    /** Texte du compteur de résultats (annoncé en aria-live) ; les prix sont ceux saisis, échappés par Twig. */
    public function getLibelleNombre(): string
    {
        $total = $this->getTotal();
        $prix = match (true) {
            '' !== $this->prixMin && '' !== $this->prixMax => \sprintf(', entre %s € et %s €', $this->prixMin, $this->prixMax),
            '' !== $this->prixMin => \sprintf(', à partir de %s €', $this->prixMin),
            '' !== $this->prixMax => \sprintf(', jusqu\'à %s €', $this->prixMax),
            default => '',
        };

        if ('' !== $this->q) {
            return \sprintf('%d %s pour « %s »%s%s', $total, $total > 1 ? 'résultats' : 'résultat', $this->q, $this->estEnStock() ? ', en stock' : '', $prix);
        }

        return \sprintf('%d %s%s%s', $total, $total > 1 ? 'pièces' : 'pièce', $this->estEnStock() ? ' en stock' : '', $prix);
    }

    /** Vrai si un tri, un filtre, un prix ou une recherche s'écarte des valeurs par défaut (hors page). */
    public function aDesFiltres(): bool
    {
        return [] !== $this->getFiltresActifs();
    }

    /**
     * Une puce par filtre actif ; `href` est l'URL sans ce filtre (repli sans JavaScript et lien partageable).
     *
     * @return list<array{cle: string, libelle: string, href: string}>
     */
    public function getFiltresActifs(): array
    {
        $puces = [];
        if ('' !== $this->q) {
            $puces[] = ['cle' => 'q', 'libelle' => \sprintf('Recherche : « %s »', $this->q)];
        }
        if (TriCatalogue::Nouveautes !== $this->getTriActuel()) {
            $puces[] = ['cle' => 'tri', 'libelle' => 'Tri : '.$this->getTriActuel()->libelle()];
        }
        if ($this->estEnStock()) {
            $puces[] = ['cle' => 'enStock', 'libelle' => 'En stock'];
        }
        if ('' !== $this->prixMin) {
            $puces[] = ['cle' => 'prixMin', 'libelle' => \sprintf('Prix ≥ %s €', $this->prixMin)];
        }
        if ('' !== $this->prixMax) {
            $puces[] = ['cle' => 'prixMax', 'libelle' => \sprintf('Prix ≤ %s €', $this->prixMax)];
        }

        return array_map(fn (array $puce): array => $puce + ['href' => $this->url([$puce['cle']])], $puces);
    }

    /** Adresse de la collection sans aucun filtre (réinitialisation). */
    public function getUrlBase(): string
    {
        return $this->url(['q', 'tri', 'enStock', 'prixMin', 'prixMax']);
    }

    /** Adresse de la page $numero avec les filtres courants (lien réel de la pagination). */
    public function urlPage(int $numero): string
    {
        return $this->url([], $numero);
    }

    public function getUrlCatalogue(): string
    {
        return $this->urls->generate('app_catalogue');
    }

    /** Borne basse (euros entiers) des prix de la collection, ou null si elle n'a aucun produit actif. */
    public function getBornePrixMin(): ?int
    {
        $bornes = $this->bornes();

        return null === $bornes ? null : intdiv($bornes['min'], 100);
    }

    /** Borne haute (euros entiers, arrondie au-dessus) des prix de la collection. */
    public function getBornePrixMax(): ?int
    {
        $bornes = $this->bornes();

        return null === $bornes ? null : intdiv($bornes['max'] + 99, 100);
    }

    public function getErreurPrixMin(): ?string
    {
        $min = self::lirePrix($this->saisiePrixMin);
        if (!$min['valide']) {
            return $min['erreur'];
        }

        return $this->fourchetteInversee() ? 'Le minimum ne peut pas dépasser le maximum : saisie non appliquée.' : null;
    }

    public function getErreurPrixMax(): ?string
    {
        return self::lirePrix($this->saisiePrixMax)['erreur'];
    }

    /**
     * Lit un prix saisi en euros sans jamais passer par un float.
     *
     * @return array{valide: bool, texte: string, centimes: int|null, erreur: string|null}
     */
    public static function lirePrix(string $saisie): array
    {
        $texte = trim($saisie);
        if ('' === $texte) {
            return ['valide' => true, 'texte' => '', 'centimes' => null, 'erreur' => null];
        }

        $centimes = CatalogueQuery::convertirEnCentimes($texte);
        if (null === $centimes) {
            return ['valide' => false, 'texte' => $texte, 'centimes' => null, 'erreur' => 'Saisissez un montant en euros, par exemple 25 ou 25,50.'];
        }
        if ($centimes > CatalogueQuery::PRIX_MAX_EN_CENTIMES) {
            return ['valide' => false, 'texte' => $texte, 'centimes' => null, 'erreur' => 'Le prix ne peut pas dépasser 100 000 €.'];
        }

        return ['valide' => true, 'texte' => $texte, 'centimes' => $centimes, 'erreur' => null];
    }

    // ------------------------------------------------------------------ interne

    private function estRequeteLive(): bool
    {
        return $this->requestStack->getMainRequest()?->attributes->has('_live_component') ?? false;
    }

    /** Consomme un jeton du limiteur « recherche » (même clé IP que le contrôleur). */
    private function rechercheAutorisee(): bool
    {
        $ip = $this->requestStack->getMainRequest()?->getClientIp();

        return $this->rechercheLimiter->create(CleLimiteur::depuisIp($ip))->consume()->isAccepted();
    }

    private function fourchetteInversee(): bool
    {
        $min = self::lirePrix($this->saisiePrixMin)['centimes'];
        $max = self::lirePrix($this->saisiePrixMax)['centimes'];

        return null !== $min && null !== $max && $min > $max;
    }

    /** @return array{min: int, max: int}|null */
    private function bornes(): ?array
    {
        if (false === $this->bornes) {
            $this->bornes = $this->lecture->bornesPrix($this->getCategorie());
        }

        return $this->bornes;
    }

    private function critere(int $page): CritereCatalogue
    {
        return new CritereCatalogue(
            $this->getCategorie(),
            '' === $this->q ? null : $this->q,
            $this->getTriActuel(),
            $this->estEnStock(),
            self::lirePrix($this->prixMin)['centimes'],
            self::lirePrix($this->prixMax)['centimes'],
            max(1, $page),
        );
    }

    /**
     * @param list<string> $sans clés de filtre à omettre
     */
    private function url(array $sans, int $page = 1): string
    {
        $parametres = [];
        if ('' !== $this->q && !\in_array('q', $sans, true)) {
            $parametres['q'] = $this->q;
        }
        if (TriCatalogue::Nouveautes !== $this->getTriActuel() && !\in_array('tri', $sans, true)) {
            $parametres['tri'] = $this->getTriActuel()->value;
        }
        if ($this->estEnStock() && !\in_array('enStock', $sans, true)) {
            $parametres['enStock'] = 1;
        }
        if ('' !== $this->prixMin && !\in_array('prixMin', $sans, true)) {
            $parametres['prixMin'] = $this->prixMin;
        }
        if ('' !== $this->prixMax && !\in_array('prixMax', $sans, true)) {
            $parametres['prixMax'] = $this->prixMax;
        }
        if ($page > 1) {
            $parametres['page'] = $page;
        }

        $categorie = $this->getCategorie();
        if (null === $categorie) {
            return $this->urls->generate('app_catalogue', $parametres);
        }

        return $this->urls->generate('app_catalogue_categorie', ['slug' => $categorie->getSlug()] + $parametres);
    }
}
