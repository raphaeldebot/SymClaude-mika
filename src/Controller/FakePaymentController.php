<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Exception\PaiementImpossibleException;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\CommandeVoter;
use App\Service\PaiementService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Banque factice (côté « externe ») : écran à trois boutons. Répond 404 si la passerelle active n'est pas la
 * passerelle factice ou si l'interrupteur « app.paiement_factice_autorise » est faux, pour que personne ne puisse marquer une commande payée par ce chemin (ADR 0004).
 */
#[IsGranted('ROLE_USER')]
#[IsGranted(CommandeVoter::PAYER, subject: 'commande', statusCode: Response::HTTP_NOT_FOUND)]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $passerelle,
        private readonly PaiementService $paiement,
        #[Autowire('%app.paiement_factice_autorise%')]
        private readonly bool $banqueFacticeAutorisee,
    ) {
    }

    #[Route('/paiement-factice/{id}', name: 'app_paiement_factice', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function afficher(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): Response
    {
        $this->exigerPasserelleFactice();

        return $this->render('paiement/factice.html.twig', ['commande' => $commande]);
    }

    #[Route('/paiement-factice/{id}/succes', name: 'app_paiement_factice_succes', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('paiement_factice', tokenKey: '_csrf_token')]
    public function succes(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): RedirectResponse
    {
        $passerelle = $this->exigerPasserelleFactice();

        try {
            $this->paiement->confirmer($commande, $passerelle->nouvelleReference());
            $this->addFlash('success', 'Paiement accepté (simulation) : merci pour votre commande !');
        } catch (PaiementImpossibleException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->versLaCommande($commande);
    }

    #[Route('/paiement-factice/{id}/echec', name: 'app_paiement_factice_echec', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('paiement_factice', tokenKey: '_csrf_token')]
    public function echec(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): RedirectResponse
    {
        $this->exigerPasserelleFactice();
        $this->paiement->signalerEchec($commande);
        $this->addFlash('error', 'Paiement refusé : fonds insuffisants (simulation). Vous pouvez réessayer.');

        return $this->versLaCommande($commande);
    }

    #[Route('/paiement-factice/{id}/abandon', name: 'app_paiement_factice_abandon', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('paiement_factice', tokenKey: '_csrf_token')]
    public function abandon(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): RedirectResponse
    {
        $this->exigerPasserelleFactice();

        try {
            $this->paiement->abandonner($commande);
            $this->addFlash('warning', 'Paiement abandonné : la commande a été annulée.');
        } catch (PaiementImpossibleException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->versLaCommande($commande);
    }

    private function exigerPasserelleFactice(): FakePaymentGateway
    {
        if (!$this->banqueFacticeAutorisee || !$this->passerelle instanceof FakePaymentGateway) {
            throw new NotFoundHttpException();
        }

        return $this->passerelle;
    }

    private function versLaCommande(Order $commande): RedirectResponse
    {
        return $this->redirectToRoute('app_compte_commande', ['id' => $commande->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
    }
}
