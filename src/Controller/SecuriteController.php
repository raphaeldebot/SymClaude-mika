<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use App\Exception\TropDInscriptionsException;
use App\Form\InscriptionType;
use App\Service\InscriptionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecuriteController extends AbstractController
{
    public function __construct(
        private readonly InscriptionService $inscriptionService,
        private readonly Security $security,
    ) {
    }

    #[Route('/connexion', name: 'app_connexion', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_catalogue');
        }

        return $this->render('securite/connexion.html.twig', [
            'dernier_email' => $authenticationUtils->getLastUsername(),
            'erreur' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/deconnexion', name: 'app_deconnexion', methods: ['POST'])]
    public function deconnexion(): never
    {
        throw new \LogicException('Interceptée par le pare-feu (clé « logout »).');
    }

    #[Route('/inscription', name: 'app_inscription', methods: ['GET', 'POST'])]
    public function inscription(Request $requete): Response
    {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_catalogue');
        }

        $formulaire = $this->createForm(InscriptionType::class);
        $formulaire->handleRequest($requete);

        $statut = Response::HTTP_OK;
        if ($formulaire->isSubmitted()) {
            $statut = Response::HTTP_UNPROCESSABLE_ENTITY;
            try {
                $this->inscriptionService->consommerTentative($requete->getClientIp());
            } catch (TropDInscriptionsException) {
                $this->addFlash('error', "Trop de tentatives d'inscription. Veuillez réessayer plus tard.");

                return $this->render('securite/inscription.html.twig', ['formulaire' => $formulaire], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }
        }

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $utilisateur = $this->inscriptionService->inscrire($formulaire->getData());
            } catch (EmailDejaUtiliseException $e) {
                $formulaire->get('email')->addError(new FormError($e->getMessage()));

                return $this->render('securite/inscription.html.twig', ['formulaire' => $formulaire], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }
            $this->security->login($utilisateur, 'form_login', 'main');
            $this->addFlash('success', \sprintf('Bienvenue, %s ! Votre compte a bien été créé.', $utilisateur->getFirstName()));

            return $this->redirectToRoute('app_catalogue');
        }

        return $this->render('securite/inscription.html.twig', [
            'formulaire' => $formulaire,
        ], new Response(status: $statut));
    }
}
