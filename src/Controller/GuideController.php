<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page éditoriale « Bien choisir sa flûte » : contenu statique, aucune logique. */
final class GuideController extends AbstractController
{
    #[Route('/guide', name: 'app_guide', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('guide/index.html.twig');
    }
}
