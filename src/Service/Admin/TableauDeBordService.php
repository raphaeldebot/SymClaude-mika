<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\CommandeRecente;
use App\Dto\Admin\EffectifCategorie;
use App\Dto\Admin\GraphiqueBarres;
use App\Dto\Admin\ProduitAReapprovisionner;
use App\Dto\Admin\StatutSynthese;
use App\Dto\Admin\TableauDeBord;
use App\Dto\Admin\VenteJour;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Agrège les indicateurs du tableau de bord du back-office (définitions : ADR 0007, § 7).
 *
 * Sept requêtes agrégées et bornées au plus, aucune entité hydratée ; montants en centimes entiers.
 */
final class TableauDeBordService
{
    /** Un produit actif dont le stock est compris entre 1 et ce seuil est « à stock faible » (les ruptures sont comptées à part). */
    public const SEUIL_STOCK_FAIBLE = 3;

    /** Longueur de la période de l'évolution des ventes, en jours (aujourd'hui compris). */
    public const JOURS_EVOLUTION = 30;

    public const NOMBRE_DERNIERES_COMMANDES = 5;
    public const NOMBRE_PRODUITS_A_REAPPROVISIONNER = 10;

    public function __construct(
        private readonly ProductRepository $produits,
        private readonly OrderRepository $commandes,
        private readonly UserRepository $utilisateurs,
        private readonly TranslatorInterface $traducteur,
        private readonly ClockInterface $horloge,
    ) {
    }

    public function calculer(): TableauDeBord
    {
        $stock = $this->produits->indicateursStock(self::SEUIL_STOCK_FAIBLE);
        $synthese = $this->commandes->syntheseParStatut();

        $parStatut = [];
        $commandesTotal = 0;
        foreach (OrderStatus::cases() as $statut) {
            $nombre = $synthese[$statut->value]['nombre'] ?? 0;
            $parStatut[] = new StatutSynthese($statut, $nombre, $synthese[$statut->value]['montant'] ?? 0);
            $commandesTotal += $nombre;
        }

        $payees = $synthese[OrderStatus::Paid->value] ?? ['nombre' => 0, 'montant' => 0];
        $expediees = $synthese[OrderStatus::Shipped->value] ?? ['nombre' => 0, 'montant' => 0];
        $remboursees = $synthese[OrderStatus::Refunded->value] ?? ['nombre' => 0, 'montant' => 0];

        $ventesParJour = $this->ventesParJour();
        $parCategorie = array_map(
            static fn (array $l): EffectifCategorie => new EffectifCategorie($l['categorie'], $l['produits']),
            $this->produits->compterActifsParCategorie(),
        );

        return new TableauDeBord(
            produitsTotal: $stock['total'],
            produitsActifs: $stock['actifs'],
            ruptures: $stock['ruptures'],
            stockFaible: $stock['faibles'],
            seuilStockFaible: self::SEUIL_STOCK_FAIBLE,
            clients: $this->utilisateurs->compterClients(),
            commandesTotal: $commandesTotal,
            commandesPayees: $payees['nombre'],
            commandesExpediees: $expediees['nombre'],
            commandesEnAttente: $synthese[OrderStatus::PendingPayment->value]['nombre'] ?? 0,
            ventesEnCentimes: $payees['montant'] + $expediees['montant'],
            commandesRemboursees: $remboursees['nombre'],
            rembourseEnCentimes: $remboursees['montant'],
            parStatut: $parStatut,
            dernieresCommandes: $this->dernieresCommandes(),
            aReapprovisionner: $this->aReapprovisionner(),
            produitsParCategorie: $parCategorie,
            ventesParJour: $ventesParJour,
            graphiqueStatuts: GraphiqueBarres::depuis(array_map(
                fn (StatutSynthese $s): array => [
                    'libelle' => $s->statut->trans($this->traducteur),
                    'valeur' => $s->nombre,
                    'classe' => 'barre--'.$s->statut->value,
                ],
                $parStatut,
            )),
            graphiqueCategories: GraphiqueBarres::depuis(array_map(
                static fn (EffectifCategorie $c): array => ['libelle' => $c->categorie, 'valeur' => $c->produits],
                $parCategorie,
            )),
            graphiqueVentes: GraphiqueBarres::depuis(array_map(
                static fn (VenteJour $v): array => ['libelle' => $v->jour->format('d/m'), 'valeur' => $v->montantEnCentimes],
                $ventesParJour,
            ), 5),
        );
    }

    /** @return list<VenteJour> un élément par jour de la période, jours sans vente à zéro (complétés ici) */
    private function ventesParJour(): array
    {
        $debut = $this->horloge->now()->setTime(0, 0)->modify('-'.(self::JOURS_EVOLUTION - 1).' days');
        $ventes = $this->commandes->ventesParJour($debut);

        $jours = [];
        for ($i = 0; $i < self::JOURS_EVOLUTION; ++$i) {
            $jour = $debut->modify('+'.$i.' days');
            $cle = $jour->format('Y-m-d');
            $jours[] = new VenteJour($jour, $ventes[$cle]['commandes'] ?? 0, $ventes[$cle]['montant'] ?? 0);
        }

        return $jours;
    }

    /** @return list<CommandeRecente> */
    private function dernieresCommandes(): array
    {
        return array_map(
            static fn (array $l): CommandeRecente => new CommandeRecente(
                $l['id']->toRfc4122(),
                trim($l['prenom'].' '.$l['nom']).' ('.$l['email'].')',
                $l['creeeLe'],
                $l['total'],
                $l['statut'],
            ),
            $this->commandes->dernieres(self::NOMBRE_DERNIERES_COMMANDES),
        );
    }

    /** @return list<ProduitAReapprovisionner> */
    private function aReapprovisionner(): array
    {
        return array_map(
            static fn (array $l): ProduitAReapprovisionner => new ProduitAReapprovisionner(
                $l['id']->toRfc4122(),
                $l['nom'],
                $l['categorie'],
                $l['stock'],
            ),
            $this->produits->aReapprovisionner(self::SEUIL_STOCK_FAIBLE, self::NOMBRE_PRODUITS_A_REAPPROVISIONNER),
        );
    }
}
