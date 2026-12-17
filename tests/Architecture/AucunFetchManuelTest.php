<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** CLAUDE.md § 4.2 : aucune requête `fetch()` / AJAX écrite à la main (tout passe par les composants Live et Turbo). */
final class AucunFetchManuelTest extends TestCase
{
    public function testAucunFetchNiXmlHttpRequestDansLesSourcesJavaScript(): void
    {
        $racine = \dirname(__DIR__, 2).'/assets';
        $trouves = [];
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));

        /** @var \SplFileInfo $fichier */
        foreach ($iterateur as $fichier) {
            $chemin = str_replace(DIRECTORY_SEPARATOR, '/', $fichier->getPathname());
            if (!$fichier->isFile() || 'js' !== $fichier->getExtension() || str_contains($chemin, '/assets/vendor/')) {
                continue;
            }
            if (1 === preg_match('/\bfetch\s*\(|XMLHttpRequest/', (string) file_get_contents($chemin))) {
                $trouves[] = $chemin;
            }
        }

        self::assertSame([], $trouves, 'Aucun fetch() ni XMLHttpRequest manuel dans assets/ (hors assets/vendor/).');
    }

    public function testLeControleurDeRechercheNUtiliseAucuneRequeteManuelle(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/recherche_controller.js');

        self::assertNotSame('', $source);
        self::assertDoesNotMatchRegularExpression('/\bfetch\s*\(|XMLHttpRequest|sendBeacon/', $source);
    }
}
