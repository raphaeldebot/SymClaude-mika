<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Route factice sous /admin, chargée en test uniquement, pour vérifier l'access_control. */
final class AdminFactice
{
    #[Route('/admin/test', name: 'test_admin_factice')]
    public function __invoke(): Response
    {
        return new Response('admin');
    }
}
