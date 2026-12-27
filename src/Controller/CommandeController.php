<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RecapitulatifPanier;
use App\Dto\ValidationCommande;
use App\Entity\User;
use App\Enum\PaysLivraison;
use App\Exception\PanierModifieException;
use App\Exception\PanierVideException;
use App\Exception\TropDArticlesException;
use App\Exception\TropDeCommandesException;
use App\Service\CommandeService;
use App\Service\PaiementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class CommandeController extends AbstractController
{
    public function __construct(
        private readonly CommandeService $commandeService,
        private readonly PaiementService $paiementService,
    )
    {
    }

    #[Route('/commande', name: 'app_commande', methods: ['GET'])]
    public function afficher(#[CurrentUser] User $client): Response
    {
        try {
            $recapitulatif = $this->commandeService->preparer();
        } catch (PanierVideException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute('app_panier');
        }

        return $this->render('commande/index.html.twig', [
            'recapitulatif' => $recapitulatif,
            'valeurs' => [
                'nomDestinataire' => trim($client->getFirstName().' '.$client->getLastName()),
                'ligne1' => '',
                'ligne2' => '',
                'codePostal' => '',
                'ville' => '',
                'pays' => PaysLivraison::parDefaut()->value,
            ],
            'erreurs' => [],
            'pays' => PaysLivraison::cases(),
        ]);
    }

    #[Route('/commande', name: 'app_commande_valider', methods: ['POST'])]
    #[IsCsrfTokenValid('commande', tokenKey: '_csrf_token')]
    public function valider(
        #[MapRequestPayload(acceptFormat: 'form')] ValidationCommande $donnees,
        #[CurrentUser] User $client,
    ): Response {
        try {
            $commande = $this->commandeService->passer($client, $donnees);
        } catch (PanierVideException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute('app_panier');
        } catch (TropDeCommandesException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute('app_panier');
        } catch (PanierModifieException $exception) {
            return $this->reafficher($exception->recapitulatif, $donnees, Response::HTTP_CONFLICT);
        } catch (TropDArticlesException $exception) {
            return $this->reafficher($exception->recapitulatif, $donnees, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Le client est envoyé vers la passerelle active (page de banque factice par défaut).
        return $this->redirect($this->paiementService->demarrer($commande), Response::HTTP_SEE_OTHER);
    }

    /** Réaffiche la page de commande en conservant l'adresse saisie. */
    private function reafficher(RecapitulatifPanier $recapitulatif, ValidationCommande $donnees, int $statut): Response
    {
        return $this->render('commande/index.html.twig', [
            'recapitulatif' => $recapitulatif,
            'valeurs' => [
                'nomDestinataire' => $donnees->nomDestinataire,
                'ligne1' => $donnees->ligne1,
                'ligne2' => $donnees->ligne2 ?? '',
                'codePostal' => $donnees->codePostal,
                'ville' => $donnees->ville,
                'pays' => $donnees->pays,
            ],
            'erreurs' => [],
            'pays' => PaysLivraison::cases(),
        ], new Response(status: $statut));
    }
}
