<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Product;
use App\Entity\User;
use App\Exception\StockInsuffisantException;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ajustement relatif du stock par l'administration (ADR 0005, décision 10) : jamais de lecture puis écriture,
 * jamais d'arithmétique négative sur la colonne UNSIGNED ; commutatif avec les ventes concurrentes.
 */
class StockService
{
    public function __construct(
        private readonly ProductRepository $produits,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.admin')]
        private readonly LoggerInterface $logger,
        private readonly Security $security,
    ) {
    }

    /**
     * @param int $delta positif : ajout ; négatif : retrait (refusé si le stock deviendrait négatif)
     *
     * @return int le nouveau stock
     *
     * @throws StockInsuffisantException si le retrait dépasse le stock disponible
     * @throws \InvalidArgumentException si le delta est nul
     */
    public function ajuster(Product $produit, int $delta, string $motif = ''): int
    {
        if (0 === $delta) {
            throw new \InvalidArgumentException('L\'ajustement ne peut pas être nul.');
        }

        if ($delta > 0) {
            $this->produits->augmenterStock($produit->getId(), $delta);
        } elseif (!$this->produits->decrementerStock($produit->getId(), -$delta)) {
            throw new StockInsuffisantException(sprintf('Le stock actuel est insuffisant pour retirer %d unité(s).', -$delta));
        }

        $this->entityManager->refresh($produit);

        $utilisateur = $this->security->getUser();
        $this->logger->info('Stock ajusté par l\'administration.', [
            'produit' => $produit->getId()->toRfc4122(),
            'delta' => $delta,
            'motif' => $motif,
            'administrateur' => $utilisateur instanceof User ? $utilisateur->getId()->toRfc4122() : null,
            'nouveauStock' => $produit->getStock(),
        ]);

        return $produit->getStock();
    }
}
