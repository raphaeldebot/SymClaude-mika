<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Donne ROLE_ADMIN à un compte existant (créé par l'inscription) : seul moyen d'obtenir le premier administrateur
 * hors dev, les fixtures y étant interdites. Aucun mot de passe n'est manipulé.
 */
#[AsCommand(name: 'app:utilisateur:promouvoir-admin', description: 'Donne le rôle administrateur à un compte existant.')]
final class PromouvoirAdminCommand
{
    private const ROLE_ADMINISTRATEUR = 'ROLE_ADMIN';

    public function __construct(
        private readonly UserRepository $utilisateurs,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.admin')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Email du compte à promouvoir.')]
        string $email,
    ): int {
        // Même normalisation que User::setEmail().
        $email = mb_strtolower(trim($email));
        $utilisateur = $this->utilisateurs->findOneBy(['email' => $email]);

        if (!$utilisateur instanceof User) {
            $io->error(sprintf('Aucun compte trouvé pour « %s ». Créez-le d\'abord par le formulaire d\'inscription.', $email));

            return Command::FAILURE;
        }

        $avant = $utilisateur->getRoles();

        if (\in_array(self::ROLE_ADMINISTRATEUR, $avant, true)) {
            $io->info(sprintf('Le compte « %s » est déjà administrateur : rien n\'a été modifié.', $email));

            return Command::SUCCESS;
        }

        // ROLE_USER est implicite (ajouté par getRoles()) : il n'est pas stocké.
        $apres = [...array_values(array_diff($avant, ['ROLE_USER'])), self::ROLE_ADMINISTRATEUR];
        $utilisateur->setRoles($apres);
        $this->entityManager->flush();

        $this->logger->warning('Utilisateur promu administrateur en ligne de commande.', [
            'utilisateur' => $utilisateur->getId()->toRfc4122(),
            'rolesAvant' => $avant,
            'rolesApres' => $apres,
        ]);

        $io->success(sprintf('Le compte « %s » est désormais administrateur.', $email));
        $io->note('Une session déjà ouverte avec ce compte sera fermée à la prochaine requête : reconnectez-vous.');

        return Command::SUCCESS;
    }
}
