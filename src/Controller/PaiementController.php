<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Security\Voter\CommandeVoter;
use App\Service\PaiementService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Point d'entrée du paiement, indépendant de la passerelle active. */
#[IsGranted('ROLE_USER')]
final class PaiementController extends AbstractController
{
    public function __construct(private readonly PaiementService $paiement)
    {
    }

    #[Route('/compte/commandes/{id}/paiement', name: 'app_paiement_demarrer', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('paiement', tokenKey: '_csrf_token')]
    #[IsGranted(CommandeVoter::PAYER, subject: 'commande', statusCode: Response::HTTP_NOT_FOUND)]
    public function demarrer(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): RedirectResponse
    {
        return $this->redirect($this->paiement->demarrer($commande), Response::HTTP_SEE_OTHER);
    }
}
