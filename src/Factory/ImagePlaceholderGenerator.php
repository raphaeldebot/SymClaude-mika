<?php

declare(strict_types=1);

namespace App\Factory;

/**
 * Génère des images de démonstration (aplat de couleur + nom) avec GD.
 * Les images ne sont pas versionnées (`public/uploads/` est ignoré par git).
 */
final class ImagePlaceholderGenerator
{
    /**
     * @param array{int, int, int} $couleur RVB
     *
     * @return string nom du fichier créé dans $dossier
     */
    public static function generer(string $dossier, string $nom, array $couleur): string
    {
        if (!is_dir($dossier) && !mkdir($dossier, 0o775, true) && !is_dir($dossier)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier « %s ».', $dossier));
        }

        $image = imagecreatetruecolor(600, 600);
        $fond = imagecolorallocate($image, ...$couleur);
        $texte = imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, $fond);

        $lignes = explode("\n", wordwrap(self::asciiser($nom), 40, "\n", true));
        $y = 300 - (int) (\count($lignes) * 9);
        foreach ($lignes as $ligne) {
            imagestring($image, 5, max(10, 300 - (int) (\strlen($ligne) * 4.5)), $y, $ligne, $texte);
            $y += 18;
        }

        $fichier = substr(md5($nom), 0, 12).'.png';
        imagepng($image, $dossier.'/'.$fichier);

        return $fichier;
    }

    /** Police GD intégrée : ASCII uniquement. */
    private static function asciiser(string $texte): string
    {
        return (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte);
    }
}
