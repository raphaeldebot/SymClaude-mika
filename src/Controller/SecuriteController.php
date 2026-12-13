<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use App\Exception\TropDInscriptionsException;
use App\Form\InscriptionType;
use App\Service\InscriptionService;
use App\Validator\EmailDisponible;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Validator\ConstraintViolationInterface;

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

        // Plafond strict déjà atteint : 429 immédiat, sans validation ni requête SQL (même réponse que plus bas).
        if ($requete->isMethod('POST')) {
            try {
                $this->inscriptionService->verifierCreationPossible($requete->getClientIp());
            } catch (TropDInscriptionsException $e) {
                return $this->reponseTropDeTentatives($e);
            }
        }

        $formulaire = $this->createForm(InscriptionType::class);
        $formulaire->handleRequest($requete);

        if (!$formulaire->isSubmitted()) {
            return $this->render('securite/inscription.html.twig', ['formulaire' => $formulaire]);
        }

        // Limiteur : plafond strict pour tout formulaire valide (création, ou email déjà pris : EmailDisponible
        // n'est évaluée que si le reste est valide), plafond plus large pour les fautes de saisie.
        try {
            if ($formulaire->isValid() || $this->emailDejaPris($formulaire)) {
                $this->inscriptionService->consommerCreation($requete->getClientIp());
            } else {
                $this->inscriptionService->consommerSoumissionInvalide($requete->getClientIp());
            }
        } catch (TropDInscriptionsException $e) {
            return $this->reponseTropDeTentatives($e);
        }

        if ($formulaire->isValid()) {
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

        return $this->render('securite/inscription.html.twig', ['formulaire' => $formulaire], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /** Réponse 429 unique, avec un formulaire neuf : les erreurs de validation (dont « compte existant ») ne doivent pas fuiter. */
    private function reponseTropDeTentatives(TropDInscriptionsException $e): Response
    {
        $reponse = new Response(status: Response::HTTP_TOO_MANY_REQUESTS, headers: ['Retry-After' => (string) $e->delaiEnSecondes]);
        $minutes = (int) ceil($e->delaiEnSecondes / 60);
        $this->addFlash('error', \sprintf("Trop de tentatives d'inscription. Veuillez réessayer dans %d minute%s.", $minutes, $minutes > 1 ? 's' : ''));

        return $this->render('securite/inscription.html.twig', ['formulaire' => $this->createForm(InscriptionType::class)], $reponse);
    }

    /**
     * Vrai si le champ email porte l'erreur « compte existant » (contrainte EmailDisponible).
     *
     * @param FormInterface<mixed> $formulaire
     */
    private function emailDejaPris(FormInterface $formulaire): bool
    {
        foreach ($formulaire->get('email')->getErrors() as $erreur) {
            $cause = $erreur->getCause();
            if ($cause instanceof ConstraintViolationInterface && $cause->getConstraint() instanceof EmailDisponible) {
                return true;
            }
        }

        return false;
    }
}
