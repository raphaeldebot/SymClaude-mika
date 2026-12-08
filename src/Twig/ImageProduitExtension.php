<?php

declare(strict_types=1);

namespace App\Twig;

use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Twig\Attribute\AsTwigFilter;

/**
 * Miniature d'une image de produit via LiipImagine.
 *
 * Le chargeur Liip est limité à `public/uploads/products` (data_root) : on ne lui transmet donc
 * que le nom de fichier, jamais l'URI complète (`/uploads/products/x.jpg`).
 */
final class ImageProduitExtension
{
    public function __construct(private readonly CacheManager $cacheManager)
    {
    }

    #[AsTwigFilter('miniature_produit')]
    public function miniature(string $uriImage, string $filtre): string
    {
        return $this->cacheManager->getBrowserPath(rawurldecode(basename(parse_url($uriImage, PHP_URL_PATH) ?: $uriImage)), $filtre);
    }
}
