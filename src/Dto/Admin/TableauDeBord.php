<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Données du tableau de bord (définitions : ADR 0007, § 7). Tous les montants sont en centimes entiers.
 */
final readonly class TableauDeBord
{
    /**
     * @param list<StatutSynthese>           $parStatut            un élément par statut (zéros inclus), dans l'ordre de l'enum
     * @param list<CommandeRecente>          $dernieresCommandes
     * @param list<ProduitAReapprovisionner> $aReapprovisionner    ruptures puis stock faible
     * @param list<EffectifCategorie>        $produitsParCategorie produits actifs
     * @param list<VenteJour>                $ventesParJour        un élément par jour de la période, jours vides à zéro
     */
    public function __construct(
        public int $produitsTotal,
        public int $produitsActifs,
        public int $ruptures,
        public int $stockFaible,
        public int $seuilStockFaible,
        public int $clients,
        public int $commandesTotal,
        public int $commandesPayees,
        public int $commandesExpediees,
        public int $commandesEnAttente,
        public int $ventesEnCentimes,
        public int $commandesRemboursees,
        public int $rembourseEnCentimes,
        public array $parStatut,
        public array $dernieresCommandes,
        public array $aReapprovisionner,
        public array $produitsParCategorie,
        public array $ventesParJour,
        public GraphiqueBarres $graphiqueStatuts,
        public GraphiqueBarres $graphiqueCategories,
        public GraphiqueBarres $graphiqueVentes,
    ) {
    }

    /** Commandes comptées dans les ventes simulées (payées + expédiées). */
    public function commandesVendues(): int
    {
        return $this->commandesPayees + $this->commandesExpediees;
    }

    /** Ventes simulées de la période affichée (30 jours). */
    public function ventesDeLaPeriode(): int
    {
        return array_sum(array_map(static fn (VenteJour $v): int => $v->montantEnCentimes, $this->ventesParJour));
    }
}
