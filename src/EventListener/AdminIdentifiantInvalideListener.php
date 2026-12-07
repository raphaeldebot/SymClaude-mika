<?php

declare(strict_types=1);

namespace App\EventListener;

use Doctrine\DBAL\Types\ConversionException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sous /admin, un identifiant qui n'est pas un UUID (routes natives d'EasyAdmin, paramètre « entityId ») provoque
 * une ConversionException de Doctrine : on la convertit en 404, comme un identifiant inconnu, au lieu d'une erreur 500.
 */
#[AsEventListener(event: 'kernel.exception')]
final class AdminIdentifiantInvalideListener
{
    public function __invoke(ExceptionEvent $evenement): void
    {
        if (!str_starts_with($evenement->getRequest()->getPathInfo(), '/admin')) {
            return;
        }

        for ($exception = $evenement->getThrowable(); null !== $exception; $exception = $exception->getPrevious()) {
            if ($exception instanceof ConversionException) {
                $evenement->setThrowable(new NotFoundHttpException('Identifiant invalide.', $evenement->getThrowable()));

                return;
            }
        }
    }
}
