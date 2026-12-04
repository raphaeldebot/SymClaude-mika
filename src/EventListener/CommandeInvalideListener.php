<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Enum\PaysLivraison;
use App\Exception\PanierVideException;
use App\Service\CommandeService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Twig\Environment;

/**
 * #[MapRequestPayload] lève une exception (422) avant l'appel du contrôleur : pour la seule route de validation
 * de la commande, on réaffiche la page avec les erreurs par champ et les valeurs saisies.
 */
#[AsEventListener(event: 'kernel.exception')]
final class CommandeInvalideListener
{
    public const ROUTE = 'app_commande_valider';

    public function __construct(
        private readonly Environment $twig,
        private readonly CommandeService $commandeService,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(ExceptionEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        if (self::ROUTE !== $requete->attributes->get('_route')) {
            return;
        }

        $echec = $this->trouverValidation($evenement->getThrowable());
        if (null === $echec) {
            return;
        }

        try {
            $recapitulatif = $this->commandeService->preparer();
        } catch (PanierVideException $exception) {
            $this->ajouterMessage($requete, 'error', $exception->getMessage());
            $evenement->setResponse(new RedirectResponse($this->urlGenerator->generate('app_panier'), Response::HTTP_SEE_OTHER));

            return;
        }

        $erreurs = [];
        foreach ($echec->getViolations() as $violation) {
            $erreurs[$violation->getPropertyPath() ?: 'general'][] = (string) $violation->getMessage();
        }

        $evenement->setResponse(new Response($this->twig->render('commande/index.html.twig', [
            'recapitulatif' => $recapitulatif,
            'valeurs' => $this->valeursSaisies($requete),
            'erreurs' => $erreurs,
            'pays' => PaysLivraison::cases(),
        ]), Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function trouverValidation(\Throwable $exception): ?ValidationFailedException
    {
        if (!$exception instanceof HttpExceptionInterface) {
            return null;
        }
        $cause = $exception->getPrevious();

        return $cause instanceof ValidationFailedException ? $cause : null;
    }

    /** @return array<string, string> */
    private function valeursSaisies(Request $requete): array
    {
        $valeurs = [];
        foreach (['nomDestinataire', 'ligne1', 'ligne2', 'codePostal', 'ville', 'pays'] as $champ) {
            $valeur = $requete->request->all()[$champ] ?? '';
            $valeurs[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $valeurs;
    }

    private function ajouterMessage(Request $requete, string $type, string $message): void
    {
        if ($requete->hasSession() && ($session = $requete->getSession()) instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
