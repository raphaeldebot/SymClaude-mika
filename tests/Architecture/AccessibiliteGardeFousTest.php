<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Garde-fous d'accessibilité vérifiables sans navigateur (lot 16) : contrastes WCAG des jetons,
 * mouvement réduit, focus jamais supprimé, son coupé par défaut, aucune lecture automatique.
 */
final class AccessibiliteGardeFousTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    /** @return array<string, string> jetons de couleur hexadécimaux du bloc :root de jetons.css */
    private function jetons(): array
    {
        $css = (string) file_get_contents(self::RACINE.'/assets/styles/jetons.css');
        self::assertSame(1, preg_match('/:root\s*\{(.*?)\n\}/s', $css, $bloc), 'Bloc :root introuvable dans jetons.css.');
        preg_match_all('/--(couleur-[a-z0-9-]+|fond-bouton-desactive)\s*:\s*(#[0-9a-fA-F]{6})\s*;/', $bloc[1], $trouves, PREG_SET_ORDER);

        $jetons = [];
        foreach ($trouves as $trouve) {
            // « couleur-texte » devient « texte » ; « fond-bouton-desactive » devient « bouton-desactive »
            $jetons[str_replace(['couleur-', 'fond-'], '', $trouve[1])] = strtolower($trouve[2]);
        }

        return $jetons;
    }

    /** @return array{int, int, int} */
    private static function rvb(string $hexa): array
    {
        return [(int) hexdec(substr($hexa, 1, 2)), (int) hexdec(substr($hexa, 3, 2)), (int) hexdec(substr($hexa, 5, 2))];
    }

    private static function luminance(string $hexa): float
    {
        $lineaires = array_map(static function (int $canal): float {
            $c = $canal / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rvb($hexa));

        return 0.2126 * $lineaires[0] + 0.7152 * $lineaires[1] + 0.0722 * $lineaires[2];
    }

    private static function contraste(string $premier, string $second): float
    {
        $a = self::luminance($premier);
        $b = self::luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** Équivalent de color-mix(in srgb, $base 88%, $teinte) : la teinte pèse 12 %. */
    private static function melange(string $base, string $teinte): string
    {
        $b = self::rvb($base);
        $t = self::rvb($teinte);

        return sprintf('#%02x%02x%02x', (int) round($b[0] * .88 + $t[0] * .12), (int) round($b[1] * .88 + $t[1] * .12), (int) round($b[2] * .88 + $t[2] * .12));
    }

    /** @return iterable<string, array{string, string, float}> */
    public static function pairesDeContraste(): iterable
    {
        $fonds = ['fond', 'surface', 'surface-2', 'jade'];

        // Texte courant : au moins 4,5:1 sur chacune des surfaces
        foreach (['texte', 'discret', 'or', 'or-clair'] as $texte) {
            foreach ($fonds as $fond) {
                yield "texte $texte sur $fond" => [$texte, $fond, 4.5];
            }
        }
        foreach (['succes', 'alerte', 'avert'] as $etat) {
            foreach ($fonds as $fond) {
                yield "état $etat sur $fond" => [$etat, $fond, 4.5];
            }
        }
        yield 'sur-or sur or' => ['sur-or', 'or', 4.5];
        yield 'sur-or sur or-clair' => ['sur-or', 'or-clair', 4.5];
        yield 'discret sur bouton désactivé' => ['discret', 'bouton-desactive', 4.5];

        // Composants d'interface et focus : au moins 3:1 (critère 1.4.11)
        foreach (['fond', 'surface', 'surface-2'] as $fond) {
            yield "bordure de contrôle sur $fond" => ['bordure-controle', $fond, 3.0];
            yield "focus or sur $fond" => ['or', $fond, 3.0];
        }
        yield 'focus or sur jade' => ['or', 'jade', 3.0];
        // Bouton secondaire du héros (bordure sur fond jade)
        yield 'bordure du bouton secondaire du héros sur jade' => ['discret', 'jade', 3.0];
    }

    #[DataProvider('pairesDeContraste')]
    public function testContrasteDesPairesDeJetons(string $premier, string $second, float $minimum): void
    {
        $couleurs = $this->jetons();
        self::assertArrayHasKey($premier, $couleurs);
        self::assertArrayHasKey($second, $couleurs);
        $ratio = self::contraste($couleurs[$premier], $couleurs[$second]);

        self::assertGreaterThanOrEqual($minimum, $ratio, sprintf('%s (%s) sur %s (%s) : %.2f:1, minimum %.1f:1.', $premier, $couleurs[$premier], $second, $couleurs[$second], $ratio, $minimum));
    }

    public function testContrasteDesMessagesFlashSurLeursFondsMelanges(): void
    {
        $couleurs = $this->jetons();

        foreach (['succes', 'alerte', 'avert', 'or'] as $etat) {
            $fond = self::melange($couleurs['surface'], $couleurs[$etat]);
            self::assertGreaterThanOrEqual(4.5, self::contraste($couleurs['texte'], $fond), "Texte sur le fond du message « $etat ».");
            self::assertGreaterThanOrEqual(4.5, self::contraste($couleurs[$etat], $fond), "Glyphe et libellé d'état « $etat » sur son propre fond.");
        }
    }

    public function testMouvementReduitCoupeAnimationsEtTransitions(): void
    {
        $css = (string) file_get_contents(self::RACINE.'/assets/styles/animations.css');

        self::assertSame(1, preg_match('/@media \(prefers-reduced-motion: reduce\)\s*\{(.*?)\n\}/s', $css, $bloc), 'Bloc prefers-reduced-motion: reduce attendu.');
        self::assertMatchesRegularExpression('/\*,\s*\*::before,\s*\*::after/', $bloc[1], 'La règle doit viser tous les éléments et pseudo-éléments.');
        foreach (['animation-duration', 'animation-iteration-count', 'transition-duration', 'scroll-behavior'] as $propriete) {
            self::assertStringContainsString($propriete, $bloc[1], "La réduction de mouvement doit neutraliser $propriete.");
        }
    }

    public function testAnimationsInfiniesSeulementPourLeChargementOuUneActionDeLUtilisateur(): void
    {
        $autorisees = ['rotation', 'recherche-pulse', 'onde-sonore', 'erreur-flottement'];
        $fautifs = [];
        foreach ((new Finder())->files()->in(self::RACINE.'/assets/styles')->name('*.css') as $fichier) {
            preg_match_all('/animation\s*:[^;]*\binfinite\b[^;]*;/', $fichier->getContents(), $declarations);
            foreach ($declarations[0] as $declaration) {
                $connue = false;
                foreach ($autorisees as $nom) {
                    $connue = $connue || str_contains($declaration, $nom);
                }
                if (!$connue) {
                    $fautifs[] = $fichier->getFilename().' : '.trim($declaration);
                }
            }
        }

        self::assertSame([], $fautifs, 'Toute animation infinie doit être fonctionnelle et listée ici (elle est coupée par prefers-reduced-motion).');
    }

    public function testLeFocusClavierNEstJamaisSupprimeSansRemplacement(): void
    {
        // Exceptions : cibles de focus programmatique (<main>) ou carte dont le contour est reporté sur le conteneur (:has).
        $autorises = ['main:focus', '.carte-lien:focus-visible', '.carte-collection-lien:focus-visible'];
        $fautifs = [];
        foreach ((new Finder())->files()->in(self::RACINE.'/assets/styles')->name(['base.css', 'composants.css', 'pages.css', 'animations.css']) as $fichier) {
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) preg_replace('#/\*.*?\*/#s', '', $fichier->getContents()), $regles, PREG_SET_ORDER);
            foreach ($regles as $regle) {
                $selecteur = trim(preg_replace('/\s+/', ' ', $regle[1]) ?? '');
                if (1 === preg_match('/outline\s*:\s*(none|0)\s*(;|$)/', $regle[2]) && !in_array($selecteur, $autorises, true)) {
                    $fautifs[] = $fichier->getFilename().' : '.$selecteur;
                }
            }
        }

        self::assertSame([], $fautifs, 'outline: none interdit sans remplacement visible.');
    }

    public function testLienDEvitementVisibleAuFocus(): void
    {
        $css = (string) file_get_contents(self::RACINE.'/assets/styles/base.css');

        self::assertMatchesRegularExpression('/\.lien-evitement:focus-visible\s*\{[^}]*transform\s*:\s*none/', $css);
        self::assertStringContainsString('scroll-padding-top', $css, 'Le focus ne doit pas être masqué par l\'en-tête collant (critère 2.4.11).');
    }

    public function testLeSonEstCoupeParDefautEtAucuneLectureAutomatique(): void
    {
        $synthese = (string) file_get_contents(self::RACINE.'/assets/lib/flute_synth.js');
        self::assertMatchesRegularExpression("/getItem\\(CLE_STOCKAGE\\)\\s*===\\s*'1'/", $synthese, 'Le son n\'est actif que si l\'utilisateur l\'a explicitement choisi.');
        self::assertMatchesRegularExpression('/catch\s*\{\s*return false;/', $synthese, 'Stockage indisponible : son coupé.');

        $base = (string) file_get_contents(self::RACINE.'/templates/base.html.twig');
        self::assertMatchesRegularExpression('/class="bouton-son".{0,400}?aria-pressed="false"/s', $base, 'Le bouton son est rendu « coupé » par le serveur.');

        foreach ((new Finder())->files()->in([self::RACINE.'/templates', self::RACINE.'/assets/controllers'])->name(['*.twig', '*.js']) as $fichier) {
            self::assertDoesNotMatchRegularExpression('/\bautoplay\b|<audio\b|new Audio\(/i', $fichier->getContents(), $fichier->getFilename().' : aucune lecture automatique ni élément audio.');
        }
    }

    public function testRaccourcisClavierDeLInstrumentRespectentLeCritere214(): void
    {
        $controleur = (string) file_get_contents(self::RACINE.'/assets/controllers/instrument_controller.js');

        self::assertMatchesRegularExpression('/if\s*\(\s*!estActif\(\)\s*&&\s*!\(.*this\.element\.contains\(cible\)/', $controleur, 'Son coupé : les touches ne jouent que si le focus est dans le panneau (WCAG 2.1.4).');
    }
}
