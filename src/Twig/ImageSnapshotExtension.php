<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * URL de l'image copiée dans une ligne de commande (snapshot) : le produit a pu être supprimé,
 * seul le nom de fichier conservé fait foi. Le résultat peut être passé au filtre « miniature_produit ».
 */
final class ImageSnapshotExtension
{
    public function __construct(
        #[Autowire('%app.uri_images_produits%')]
        private readonly string $uriImages,
    ) {
    }

    #[AsTwigFunction('url_image_snapshot')]
    public function urlImage(?string $nomFichier): ?string
    {
        if (null === $nomFichier || '' === $nomFichier) {
            return null;
        }

        return rtrim($this->uriImages, '/').'/'.rawurlencode(basename($nomFichier));
    }
}
