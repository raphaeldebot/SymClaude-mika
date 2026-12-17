<?php

declare(strict_types=1);

namespace App\Command;

use App\Factory\IllustrationInstrumentGenerator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Remplace les illustrations de démonstration « v4 » par le rendu « v5 » du générateur GD, sans recharger les fixtures.
 *
 * Usage :
 *   docker compose exec php php bin/console app:illustrations:regenerer              # simulation (par défaut) : liste, n'écrit rien
 *   docker compose exec php php bin/console app:illustrations:regenerer --dry-run    # idem, explicite
 *   docker compose exec php php bin/console app:illustrations:regenerer --force      # applique
 *
 * Garanties :
 *  - seuls sont concernés les produits dont `image_filename` est EXACTEMENT le nom de fichier que le générateur
 *    produisait (v4) pour leur nom : jamais une image envoyée par l'administration ;
 *  - le nouveau fichier v5 est écrit à côté de l'ancien ; les anciens fichiers ne sont jamais supprimés
 *    (ils peuvent encore servir à des instantanés de commande) ;
 *  - seule la colonne `image_filename` est modifiée (comparaison avec l'ancienne valeur, dans une transaction) :
 *    ni `updated_at`, ni prix, ni stock, ni commandes ;
 *  - les fixtures ne sont pas rechargées ;
 *  - `--force` refusé hors environnements `dev` et `test` (liste blanche) ; la simulation reste possible.
 * Les miniatures Liip des nouvelles images sont créées au premier affichage.
 */
#[AsCommand(
    name: 'app:illustrations:regenerer',
    description: 'Régénère (rendu v5) les illustrations générées des produits de démo ; simulation par défaut, --force pour appliquer.',
)]
final class RegenererIllustrationsCommand extends Command
{
    /** Environnements où l'écriture (--force) est permise ; la simulation reste possible partout. */
    private const ENVIRONNEMENTS_AUTORISES = ['dev', 'test'];

    public function __construct(
        private readonly Connection $connexion,
        private readonly IllustrationInstrumentGenerator $generateur,
        #[Autowire('%kernel.environment%')]
        private readonly string $environnement,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simule seulement (comportement par défaut) : liste sans rien écrire')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Applique : écrit les nouveaux fichiers et met à jour image_filename');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Liste blanche : toute autre valeur (prod, staging, preprod…) est refusée pour l'écriture.
        if ($input->getOption('force') && !\in_array($this->environnement, self::ENVIRONNEMENTS_AUTORISES, true)) {
            $io->error(\sprintf('Cette commande est réservée aux données de démonstration : --force est refusé en environnement « %s » (autorisés : %s).', $this->environnement, implode(', ', self::ENVIRONNEMENTS_AUTORISES)));

            return Command::FAILURE;
        }
        if ($input->getOption('force') && $input->getOption('dry-run')) {
            $io->error('Les options --force et --dry-run sont incompatibles.');

            return Command::INVALID;
        }
        $appliquer = (bool) $input->getOption('force');

        /** @var list<array{id: string, name: string, image_filename: string}> $produits */
        $produits = $this->connexion->fetchAllAssociative('SELECT id, name, image_filename FROM product WHERE image_filename IS NOT NULL ORDER BY name');

        $aTraiter = [];
        $dejaAJour = 0;
        $autres = 0;
        foreach ($produits as $produit) {
            if ($produit['image_filename'] === IllustrationInstrumentGenerator::nomFichier($produit['name'])) {
                ++$dejaAJour;
            } elseif ($produit['image_filename'] === IllustrationInstrumentGenerator::nomFichier($produit['name'], 'v4')) {
                $aTraiter[] = $produit;
            } else {
                ++$autres;
            }
        }

        $io->title($appliquer ? 'Régénération des illustrations (écriture)' : 'Régénération des illustrations (simulation : rien n\'est écrit)');
        $io->writeln(\sprintf('%d produit(s) à régénérer, %d déjà au rendu %s, %d avec une autre image (non touchés).', \count($aTraiter), $dejaAJour, IllustrationInstrumentGenerator::VERSION, $autres));
        foreach ($aTraiter as $produit) {
            $io->writeln(\sprintf(' - %s : %s -> %s', $produit['name'], $produit['image_filename'], IllustrationInstrumentGenerator::nomFichier($produit['name'])));
        }

        if (!$appliquer) {
            $io->note('Simulation : relancer avec --force pour appliquer.');

            return Command::SUCCESS;
        }
        if ([] === $aTraiter) {
            $io->success('Rien à faire.');

            return Command::SUCCESS;
        }

        // Les fichiers d'abord (un échec ici ne change rien en base), puis la base en une seule transaction.
        $nouveaux = [];
        foreach ($aTraiter as $produit) {
            $nouveaux[$produit['name']] = $this->generateur->generer($produit['name']);
        }

        $modifies = $this->connexion->transactional(function (Connection $c) use ($aTraiter, $nouveaux): int {
            $n = 0;
            foreach ($aTraiter as $produit) {
                $n += (int) $c->executeStatement(
                    'UPDATE product SET image_filename = :nouveau WHERE id = :id AND image_filename = :ancien',
                    ['nouveau' => $nouveaux[$produit['name']], 'id' => $produit['id'], 'ancien' => $produit['image_filename']],
                    ['id' => ParameterType::BINARY],
                );
            }

            return $n;
        });

        $io->success(\sprintf('%d produit(s) mis à jour ; les anciens fichiers sont conservés.', $modifies));

        return Command::SUCCESS;
    }
}
