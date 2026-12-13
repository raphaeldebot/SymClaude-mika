<?php

declare(strict_types=1);

namespace App\Tests\Design;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Vérifie les contrastes WCAG des jetons de `assets/styles/jetons.css` (ADR 0006, § 2.2). */
final class ContrasteJetonsTest extends TestCase
{
    /** @var array<string, string> jeton => valeur brute */
    private static array $jetons = [];

    public static function setUpBeforeClass(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../assets/styles/jetons.css');
        // Seules les valeurs par défaut comptent : on ignore les surcharges des @media (ex. prefers-contrast).
        $css = explode('@media', $css)[0];
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/i', $css, $m, \PREG_SET_ORDER);
        foreach ($m as $ligne) {
            self::$jetons[$ligne[1]] = trim($ligne[2]);
        }
    }

    /** @return array{int, int, int} */
    private static function rgb(string $valeur): array
    {
        $valeur = trim($valeur);
        if (1 === preg_match('/^#([0-9a-f]{6})$/i', $valeur, $h)) {
            return [hexdec(substr($h[1], 0, 2)), hexdec(substr($h[1], 2, 2)), hexdec(substr($h[1], 4, 2))];
        }
        if (1 === preg_match('/^var\((--[a-z0-9-]+)\)$/i', $valeur, $v)) {
            return self::rgb(self::$jetons[$v[1]] ?? self::fail('Jeton inconnu : '.$v[1]));
        }
        // color-mix(in srgb, A p%, B) : interpolation dans l'espace sRGB, comme le navigateur.
        if (1 === preg_match('/^color-mix\(in srgb,\s*(.+?)\s+(\d+)%\s*,\s*(.+)\)$/i', $valeur, $c)) {
            $a = self::rgb($c[1]);
            $b = self::rgb($c[3]);
            $p = (int) $c[2] / 100;

            return [(int) round($a[0] * $p + $b[0] * (1 - $p)), (int) round($a[1] * $p + $b[1] * (1 - $p)), (int) round($a[2] * $p + $b[2] * (1 - $p))];
        }

        self::fail('Valeur de couleur non gérée : '.$valeur);
    }

    private static function luminance(string $jeton): float
    {
        $canaux = array_map(static function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb(self::$jetons[$jeton] ?? self::fail('Jeton absent de jetons.css : '.$jeton)));

        return 0.2126 * $canaux[0] + 0.7152 * $canaux[1] + 0.0722 * $canaux[2];
    }

    private static function ratio(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** @return iterable<string, array{string, string, float}> */
    public static function pairesTexte(): iterable
    {
        $fonds = ['--couleur-fond', '--couleur-surface', '--couleur-surface-2', '--couleur-jade'];
        foreach (['--couleur-texte', '--couleur-discret', '--couleur-or', '--couleur-or-clair', '--couleur-succes', '--couleur-alerte', '--couleur-avert'] as $texte) {
            foreach ($fonds as $fond) {
                yield "$texte sur $fond" => [$texte, $fond, 4.5];
            }
        }
        yield 'texte sur or (bouton principal, badge)' => ['--couleur-sur-or', '--couleur-or', 4.5];
        yield 'texte sur or clair (bouton survolé)' => ['--couleur-sur-or', '--couleur-or-clair', 4.5];
        yield 'discret sur bouton désactivé' => ['--couleur-discret', '--fond-bouton-desactive', 4.5];
        foreach ([
            'succes' => '--couleur-succes', 'alerte' => '--couleur-alerte', 'avert' => '--couleur-avert', 'info' => '--couleur-or',
        ] as $etat => $couleurEtat) {
            yield "ivoire sur flash $etat" => ['--couleur-texte', "--fond-flash-$etat", 4.5];
            yield "couleur d'état sur flash $etat" => [$couleurEtat, "--fond-flash-$etat", 4.5];
            yield "discret sur flash $etat" => ['--couleur-discret', "--fond-flash-$etat", 4.5];
        }
    }

    #[DataProvider('pairesTexte')]
    public function testContrasteDuTexteAuMoinsAA(string $texte, string $fond, float $minimum): void
    {
        $ratio = self::ratio($texte, $fond);

        self::assertGreaterThanOrEqual($minimum, $ratio, \sprintf('Contraste insuffisant : %s sur %s = %.2f:1 (minimum %.1f:1).', $texte, $fond, $ratio, $minimum));
    }

    /** @return iterable<string, array{string, string}> */
    public static function pairesNonTextuelles(): iterable
    {
        foreach (['--couleur-fond', '--couleur-surface', '--couleur-surface-2'] as $fond) {
            yield "bordure de champ sur $fond" => ['--couleur-bordure-controle', $fond];
        }
        foreach (['--couleur-fond', '--couleur-surface', '--couleur-jade'] as $fond) {
            yield "anneau de focus or sur $fond" => ['--couleur-or', $fond];
        }
    }

    #[DataProvider('pairesNonTextuelles')]
    public function testContrasteNonTextuelAuMoinsTroisPourUn(string $element, string $fond): void
    {
        $ratio = self::ratio($element, $fond);

        self::assertGreaterThanOrEqual(3.0, $ratio, \sprintf('Contraste non textuel insuffisant : %s sur %s = %.2f:1 (minimum 3:1).', $element, $fond, $ratio));
    }

    public function testLeBoisEtLaBordureDecorativeNeSontPasDestinesAuTexte(): void
    {
        // Documenté dans l'ADR : ces jetons échouent volontairement l'AA et sont réservés au décor.
        self::assertLessThan(4.5, self::ratio('--couleur-bois', '--couleur-fond'), 'Le bois ne doit pas être utilisable comme texte.');
        self::assertLessThan(3.0, self::ratio('--couleur-bordure', '--couleur-fond'), 'La bordure décorative ne doit pas être le seul indicateur d\'un contrôle.');
    }

    public function testRatiosDeReferenceDeLADR(): void
    {
        self::assertEqualsWithDelta(14.34, self::ratio('--couleur-texte', '--couleur-fond'), 0.05);
        self::assertEqualsWithDelta(8.02, self::ratio('--couleur-or', '--couleur-fond'), 0.05);
        self::assertEqualsWithDelta(3.99, self::ratio('--couleur-bordure-controle', '--couleur-fond'), 0.05);
    }

    public function testLesCinqCouleursDeLaPaletteSontPresentes(): void
    {
        $css = strtolower((string) file_get_contents(__DIR__.'/../../assets/styles/jetons.css'));

        foreach (['#141813', '#253d30', '#c9a96e', '#79523b', '#ede5d5'] as $couleur) {
            self::assertStringContainsString($couleur, $css, 'La couleur de palette '.$couleur.' doit figurer dans jetons.css.');
        }
    }
}
