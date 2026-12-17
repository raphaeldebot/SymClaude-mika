<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\Suggestions;
use App\Service\Catalogue\LectureCatalogue;
use App\Service\CleLimiteur;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Recherche prédictive de l'en-tête (motif combobox WAI-ARIA, interactions locales dans le contrôleur Stimulus « recherche »).
 *
 * N'affiche que des suggestions (6 produits et 3 collections au plus) ; la page de résultats reste /catalogue?q=…
 * (formulaire GET classique, fonctionnel sans JavaScript). Aucune requête SQL en dessous de 2 caractères ni
 * pour la valeur préremplie par la page (celle de l'URL) ; le limiteur « suggestions » n'est consommé que lorsqu'une recherche a lieu.
 */
#[AsLiveComponent('RechercheEntete')]
final class RechercheEnteteComponent
{
    use DefaultActionTrait;

    /** Saisie de l'utilisateur (modifiable côté client, donc non fiable : bornée par LectureCatalogue). */
    #[LiveProp(writable: true)]
    public string $q = '';

    /** Valeur préremplie au chargement de la page : tant que la saisie n'a pas changé, rien n'est cherché. */
    #[LiveProp]
    public string $qInitial = '';

    private ?Suggestions $suggestions = null;
    private bool $limiteAtteinte = false;
    private bool $calcule = false;

    public function __construct(
        private readonly LectureCatalogue $lecture,
        private readonly RequestStack $requestStack,
        private readonly RateLimiterFactoryInterface $suggestionsLimiter,
    ) {
    }

    public function mount(string $q = ''): void
    {
        $this->q = $this->qInitial = $q;
    }

    /** Saisie nettoyée ; vide si elle compte moins de 2 caractères. */
    public function getTerme(): string
    {
        return LectureCatalogue::normaliserSaisie($this->q);
    }

    /** Suggestions à afficher ; null si aucune recherche n'a lieu (saisie trop courte, valeur préremplie ou limite atteinte). */
    public function getSuggestions(): ?Suggestions
    {
        $this->calculer();

        return $this->suggestions;
    }

    /** Vrai si le plafond de suggestions par IP est atteint (aucune requête SQL n'a alors été exécutée). */
    public function getLimiteAtteinte(): bool
    {
        $this->calculer();

        return $this->limiteAtteinte;
    }

    private function calculer(): void
    {
        if ($this->calcule) {
            return;
        }
        $this->calcule = true;

        $terme = $this->getTerme();
        if ('' === $terme || $this->q === $this->qInitial) {
            return;
        }

        $ip = $this->requestStack->getCurrentRequest()?->getClientIp();
        if (!$this->suggestionsLimiter->create(CleLimiteur::depuisIp($ip))->consume()->isAccepted()) {
            $this->limiteAtteinte = true;

            return;
        }

        $this->suggestions = $this->lecture->suggestions($terme);
    }
}
