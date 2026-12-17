<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Garde-fous de l'ADR 0006 : l'ancienne identité (néon, « Les Flûtes Magiques ») ne doit pas revenir. */
final class IdentiteVisuelleGardeFousTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    /**
     * @param list<string>      $dossiers  relatifs à la racine du projet
     * @param list<string>      $exclusions fragments de chemin (relatif au dossier) à ignorer
     *
     * @return list<string> chemins relatifs des fichiers contenant le motif (expression régulière)
     */
    private function fichiersContenant(string $motifRegex, array $dossiers, array $exclusions = []): array
    {
        $fautifs = [];
        foreach ($dossiers as $dossier) {
            $finder = (new Finder())->files()->in(self::RACINE.'/'.$dossier)
                ->name(['*.twig', '*.css', '*.js', '*.yaml', '*.yml', '*.php', '*.md', '*.txt', '*.svg', '*.json', '*.neon']);
            foreach ($finder as $fichier) {
                $chemin = str_replace('\\', '/', $fichier->getRelativePathname());
                foreach ($exclusions as $fragment) {
                    if (str_contains($chemin, $fragment)) {
                        continue 2;
                    }
                }
                if (1 === preg_match($motifRegex, $fichier->getContents())) {
                    $fautifs[] = $dossier.'/'.$chemin;
                }
            }
        }

        return $fautifs;
    }

    public function testPlusAucuneTraceDeLAncienNomDeBoutique(): void
    {
        $fautifs = $this->fichiersContenant('/Fl[uû]tes\s+Magiques|lesflutesmagiques|les-flutes-magiques/iu', ['templates', 'assets', 'config', 'src']);

        self::assertSame([], $fautifs, 'L\'ancien nom « Les Flûtes Magiques » ne doit plus apparaître (marque : Sylphéa).');
    }

    public function testPlusDeTraceDuDesignNeon(): void
    {
        $motif = '/#27e8ff|#ff3fd8|--cyan|--magenta|starfield|tilt|glitch|Orbitron|Exo 2/i';

        // Les courriels n'embarquent que la palette Sylphéa ; ils sont néanmoins couverts par ce contrôle.
        $fautifs = $this->fichiersContenant($motif, ['assets', 'templates'], ['vendor/']);

        self::assertSame([], $fautifs, 'Vestiges du design néon (couleurs, starfield, tilt, glitch, polices Orbitron / Exo 2).');
    }

    public function testAucunAttributStyleDansLesGabaritsDeLaBoutique(): void
    {
        $fautifs = $this->fichiersContenant('/<[a-z][^>]*\sstyle\s*=/is', ['templates'], ['emails/', 'admin/', 'bundles/']);

        self::assertSame([], $fautifs, 'Aucun attribut style= hors admin et courriels (compatibilité CSP sans unsafe-inline).');
    }

    public function testAucunImagineFilterDansLesGabarits(): void
    {
        $fautifs = $this->fichiersContenant('/imagine_filter/', ['templates']);

        self::assertSame([], $fautifs, 'Les gabarits doivent utiliser le filtre miniature_produit, jamais imagine_filter.');
    }

    public function testAucuneRessourceExterneNiDataUriDansLesFeuillesDeStyle(): void
    {
        self::assertSame([], $this->fichiersContenant('#https?://#i', ['assets/styles']), 'Aucune URL absolue dans les CSS.');
        self::assertSame([], $this->fichiersContenant('/\bdata:/i', ['assets/styles']), 'Aucune data: URI dans les CSS.');
        self::assertSame([], $this->fichiersContenant('/fonts\.googleapis|fonts\.gstatic|cdn\./i', ['templates', 'assets'], ['vendor/']), 'Aucun CDN de polices ou de scripts.');
    }

    public function testPolicesAutoHebergeesEtLicencesPresentes(): void
    {
        foreach ([
            'assets/fonts/cormorant-garamond-latin-wght-normal.woff2',
            'assets/fonts/inter-latin-wght-normal.woff2',
            'assets/fonts/LICENSE-cormorant-garamond.txt',
            'assets/fonts/LICENSE-inter.txt',
            'assets/fonts/LICENCES.md',
        ] as $fichier) {
            self::assertFileExists(self::RACINE.'/'.$fichier, $fichier.' doit exister.');
            self::assertGreaterThan(0, filesize(self::RACINE.'/'.$fichier), $fichier.' ne doit pas être vide.');
        }

        $licence = (string) file_get_contents(self::RACINE.'/assets/fonts/LICENSE-inter.txt');
        self::assertStringContainsString('SIL OPEN FONT LICENSE', strtoupper($licence), 'Inter doit être livrée avec sa licence OFL.');
        $licence = (string) file_get_contents(self::RACINE.'/assets/fonts/LICENSE-cormorant-garamond.txt');
        self::assertStringContainsString('SIL OPEN FONT LICENSE', strtoupper($licence), 'Cormorant Garamond doit être livrée avec sa licence OFL.');
    }

    public function testAnciennesPolicesSupprimees(): void
    {
        self::assertSame([], glob(self::RACINE.'/assets/fonts/*orbitron*') ?: [], 'Orbitron doit être supprimée.');
        self::assertSame([], glob(self::RACINE.'/assets/fonts/*exo-2*') ?: [], 'Exo 2 doit être supprimée.');
    }

    public function testLesPolicesPrechargeesExistentDansAssets(): void
    {
        $base = (string) file_get_contents(self::RACINE.'/templates/base.html.twig');
        self::assertSame(2, preg_match_all("#asset\\('fonts/([a-z0-9.-]+\\.woff2)'\\)#", $base, $correspondances), 'Le gabarit de base précharge les polices.');
        foreach ($correspondances[1] as $police) {
            self::assertFileExists(self::RACINE.'/assets/fonts/'.$police, 'Police préchargée introuvable : '.$police);
        }
    }

    public function testFaviconSvgPresentEtSobre(): void
    {
        $chemin = self::RACINE.'/public/favicon.svg';
        self::assertFileExists($chemin);
        $svg = (string) file_get_contents($chemin);
        self::assertStringContainsString('<svg', $svg);
        self::assertStringNotContainsString('<script', $svg, 'Le favicon ne doit contenir aucun script.');
        self::assertStringNotContainsString('<text', $svg, 'Le favicon ne doit contenir aucun texte (pas de police).');
        self::assertDoesNotMatchRegularExpression('#(href|src)\s*=\s*["\']https?://#i', $svg, 'Le favicon ne doit référencer aucune ressource externe.');
    }

    public function testPrefersReducedMotionPresentDansLesAnimations(): void
    {
        $css = (string) file_get_contents(self::RACINE.'/assets/styles/animations.css');

        self::assertStringContainsString('prefers-reduced-motion', $css);
        self::assertStringContainsString('reduce', $css);
    }

    public function testAucunStyleNeCreeDeTexteAvecLaCouleurBois(): void
    {
        // La couleur bois (2,64:1 sur le fond) est réservée au décor : jamais à `color:` (ADR 0006, § 2.1).
        $fautifs = [];
        foreach ((new Finder())->files()->in(self::RACINE.'/assets/styles')->name('*.css') as $fichier) {
            if (1 === preg_match('/(?<![-\w])color\s*:\s*var\(--couleur-bois\)/', $fichier->getContents())) {
                $fautifs[] = $fichier->getFilename();
            }
        }

        self::assertSame([], $fautifs, 'La couleur bois ne doit pas servir de couleur de texte (contraste insuffisant).');
    }

    public function testTitreDeCarteNEstJamaisTronque(): void
    {
        foreach ((new Finder())->files()->in(self::RACINE.'/assets/styles')->name('*.css') as $fichier) {
            preg_match_all('/\.carte-titre\s*\{([^}]*)\}/', $fichier->getContents(), $blocs);
            foreach ($blocs[1] as $declarations) {
                self::assertStringNotContainsString('line-clamp', $declarations, $fichier->getFilename().' : les titres de carte s\'affichent en entier.');
            }
        }
    }
}
