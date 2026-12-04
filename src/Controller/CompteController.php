<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PaginationQuery;
use App\Entity\Order;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Security\Voter\CommandeVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CompteController extends AbstractController
{
    private const COMMANDES_PAR_PAGE = 10;
    private const DERNIERES_COMMANDES = 3;

    public function __construct(private readonly OrderRepository $commandes)
    {
    }

    #[Route('/compte', name: 'app_compte', methods: ['GET'])]
    public function index(#[CurrentUser] User $client): Response
    {
        return $this->render('compte/index.html.twig', [
            'commandes' => $this->commandes->paginerPourClient($client, 1, self::DERNIERES_COMMANDES),
        ]);
    }

    #[Route('/compte/commandes', name: 'app_compte_commandes', methods: ['GET'])]
    public function commandes(#[CurrentUser] User $client, #[MapQueryString] PaginationQuery $requete = new PaginationQuery()): Response
    {
        $page = $this->commandes->paginerPourClient($client, $requete->page, self::COMMANDES_PAR_PAGE);

        return $this->render('compte/commandes.html.twig', [
            'commandes' => $page,
            'pageCourante' => $requete->page,
            'nbPages' => max(1, (int) ceil(\count($page) / self::COMMANDES_PAR_PAGE)),
        ]);
    }

    #[Route('/compte/commandes/{id}', name: 'app_compte_commande', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(CommandeVoter::VOIR, subject: 'commande', statusCode: Response::HTTP_NOT_FOUND)]
    public function commande(#[MapEntity(expr: 'repository.trouverAvecLignes(id)')] Order $commande): Response
    {
        return $this->render('compte/commande.html.twig', ['commande' => $commande]);
    }
}
