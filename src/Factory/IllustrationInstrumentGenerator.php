<?php

declare(strict_types=1);

namespace App\Factory;

use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Dessine, avec GD uniquement, l'illustration PNG d'un ocarina ou d'un pipeau « magique du futur »
 * (néon cyberpunk / fantasy). Le rendu est déterministe : la graine dérive du nom du produit
 * (teinte, nombre de trous, runes, taille, inclinaison, densité d'étoiles).
 *
 * Technique : dessin en 2x (1800 px) puis réduction à 900 px avec `imagecopyresampled`
 * (GD n'a pas d'anticrénelage pour les formes pleines). Les halos sont obtenus en superposant
 * des formes très transparentes, puis un trait fin et clair. Les images ne sont pas versionnées
 * (`public/uploads/` est ignoré par git).
 */
final class IllustrationInstrumentGenerator
{
    private const TAILLE_FINALE = 900;
    private const TAILLE = 1800; // rendu en 2x

    /** Teintes néon dominantes. */
    private const TEINTES = [
        'cyan' => [0, 235, 255],
        'magenta' => [255, 45, 205],
        'or' => [255, 190, 60],
        'emeraude' => [40, 255, 165],
        'violet' => [175, 105, 255],
        'rose' => [255, 100, 150],
    ];

    /** Matières reconnues dans le nom (couleur du corps de l'instrument). */
    private const MATIERES = [
        'buis' => [214, 178, 100],
        'érable' => [200, 140, 80],
        'erable' => [200, 140, 80],
        'olivier' => [140, 150, 70],
        'poirier' => [175, 112, 72],
        'bois de rose' => [175, 70, 95],
        'porcelaine' => [225, 225, 240],
        'laiton' => [205, 160, 60],
        'résine' => [70, 70, 100],
        'resine' => [70, 70, 100],
        'plastique' => [215, 90, 70],
        'terre cuite' => [175, 95, 62],
        'céramique' => [90, 120, 170],
        'ceramique' => [90, 120, 170],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/products')]
        private readonly string $dossier,
    ) {
    }

    /** @return string nom du fichier PNG créé dans le dossier des images produits */
    public function generer(string $nom): string
    {
        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0o775, true) && !is_dir($this->dossier)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier « %s ».', $this->dossier));
        }

        $fichier = substr(md5('illustration-v2|'.$nom), 0, 12).'.png';
        $image = $this->dessiner($nom);
        imagepng($image, $this->dossier.'/'.$fichier, 6);

        return $fichier;
    }

    /** Dessine l'illustration complète (image carrée de TAILLE_FINALE px). */
    public function dessiner(string $nom): \GdImage
    {
        $minuscule = mb_strtolower($nom);
        $rng = new Randomizer(new Mt19937(crc32($nom)));
        $teintes = array_values(self::TEINTES);
        $accent = $teintes[$rng->getInt(0, \count($teintes) - 1)];
        $secondaire = $teintes[$rng->getInt(0, \count($teintes) - 1)];
        if ($secondaire === $accent) {
            $secondaire = [255, 255, 255];
        }
        $estPipeau = str_contains($minuscule, 'pipeau');

        $img = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagealphablending($img, true);
        $this->fond($img, $rng, $accent, $secondaire);

        $echelle = $this->echelle($minuscule, $estPipeau) * $rng->getFloat(0.95, 1.05);
        $matiere = $this->matiere($minuscule, $rng, $accent);
        $trous = preg_match('/(\d+)\s*trous/u', $minuscule, $m) === 1 ? (int) $m[1] : $rng->getInt(6, 12);

        $exclusions = [];
        if ($estPipeau) {
            $exclusions = $this->pipeau($img, $rng, $accent, $secondaire, $matiere, $echelle, $trous);
        } else {
            $multi = str_contains($minuscule, 'double') || str_contains($minuscule, 'triple');
            $exclusions = $this->ocarina($img, $rng, $accent, $secondaire, $matiere, $echelle, $trous, $multi);
        }

        $this->etincelles($img, $rng, $accent, $secondaire, $exclusions);

        $final = imagecreatetruecolor(self::TAILLE_FINALE, self::TAILLE_FINALE);
        imagecopyresampled($final, $img, 0, 0, 0, 0, self::TAILLE_FINALE, self::TAILLE_FINALE, self::TAILLE, self::TAILLE);

        return $final;
    }

    // ---------------------------------------------------------------- variantes

    private function echelle(string $nom, bool $estPipeau): float
    {
        $e = 1.0;
        foreach ([
            'basse' => 1.28, 'ténor' => 1.1, 'tenor' => 1.1, 'alto' => 1.05, 'sopranino' => 0.8,
            'pendentif' => 0.72, 'poisson' => 0.85, 'double' => 1.08, 'triple' => 1.12, 'soprano' => 0.95,
        ] as $indice => $facteur) {
            if (str_contains($nom, $indice)) {
                $e = $facteur;
                break;
            }
        }

        return $estPipeau ? min($e, 1.1) : $e;
    }

    /** @return array{int, int, int} */
    private function matiere(string $nom, Randomizer $rng, array $accent): array
    {
        foreach (self::MATIERES as $mot => $couleur) {
            if (str_contains($nom, $mot)) {
                return $couleur;
            }
        }

        return $this->melanger([120, 120, 150], $accent, 0.4 + $rng->getFloat(0, 0.2));
    }

    // ---------------------------------------------------------------- fond

    private function fond(\GdImage $img, Randomizer $rng, array $accent, array $secondaire): void
    {
        // Dégradé radial + nébuleuses calculés en basse résolution puis agrandis (rendu doux).
        $n = 120;
        $petit = imagecreatetruecolor($n, $n);
        $nuit = [6, 10, 40];
        $violet = [62, 24, 112];
        $cx = $n * $rng->getFloat(0.4, 0.6);
        $cy = $n * $rng->getFloat(0.35, 0.5);
        $blobs = [];
        foreach ([$accent, $secondaire, $accent] as $couleur) {
            $blobs[] = [$rng->getFloat(0.1, 0.9) * $n, $rng->getFloat(0.1, 0.9) * $n, $rng->getFloat(0.12, 0.25) * $n, $couleur];
        }
        for ($y = 0; $y < $n; ++$y) {
            for ($x = 0; $x < $n; ++$x) {
                $d = min(1.0, hypot($x - $cx, $y - $cy) / ($n * 0.75));
                $c = $this->melanger($violet, $nuit, $d ** 0.8);
                foreach ($blobs as [$bx, $by, $br, $bc]) {
                    $i = exp(-(((($x - $bx) ** 2) + (($y - $by) ** 2)) / (2 * $br * $br))) * 0.22;
                    $c = $this->melanger($c, $bc, $i);
                }
                imagesetpixel($petit, $x, $y, (int) imagecolorallocate($petit, ...$c));
            }
        }
        imagecopyresampled($img, $petit, 0, 0, 0, 0, self::TAILLE, self::TAILLE, $n, $n);

        // Grille holographique en perspective, dans le bas.
        $s = self::TAILLE;
        $horizon = (int) ($s * 0.76);
        imagesetthickness($img, 2);
        for ($i = 0; $i < 9; ++$i) {
            $t = ($i / 8) ** 2;
            $y = (int) ($horizon + $t * ($s - $horizon));
            imageline($img, 0, $y, $s, $y, $this->col($img, $accent, 112 - (int) ($t * 25)));
        }
        for ($i = -12; $i <= 12; ++$i) {
            imageline($img, (int) ($s / 2 + $i * 28), $horizon, (int) ($s / 2 + $i * 190), $s, $this->col($img, $accent, 114));
        }
        imagesetthickness($img, 1);

        // Étoiles : densité variable.
        $nb = $rng->getInt(150, 420);
        for ($i = 0; $i < $nb; ++$i) {
            $x = $rng->getInt(0, $s - 1);
            $y = $rng->getInt(0, (int) ($s * 0.9));
            $r = $rng->getInt(1, 4);
            $teinte = $rng->getInt(0, 3) === 0 ? $secondaire : [255, 255, 255];
            if ($r >= 3) {
                imagefilledellipse($img, $x, $y, $r * 6, $r * 6, $this->col($img, $teinte, 119));
            }
            imagefilledellipse($img, $x, $y, $r * 2, $r * 2, $this->col($img, $teinte, $rng->getInt(10, 70)));
        }
    }

    // ---------------------------------------------------------------- ocarina

    private function ocarina(\GdImage $img, Randomizer $rng, array $accent, array $sec, array $matiere, float $sc, int $nTrous, bool $multi): array
    {
        $s = self::TAILLE;
        $L = 0.46 * $s * $sc * ($multi ? 1.08 : 1.0);
        $W = 0.34 * $s * $sc * ($multi ? 1.18 : 1.0);
        $cx = $s * $rng->getFloat(0.46, 0.54);
        $cy = $s * $rng->getFloat(0.44, 0.5);
        $theta = deg2rad($rng->getInt(-30, 30));
        $rep = $this->repere($cx, $cy, $theta);
        $uMax = $L / 2 + $L * 0.24;

        // Sol lumineux et aura.
        $this->lueurSol($img, $cx, $s * 0.82, $s * 0.3 * $sc, $accent);
        $this->aura($img, [[$cx, $cy, $W * 0.75 + 60]], $accent);

        // Halo (formes élargies très transparentes), embouchure puis corps.
        $bouche = static fn (float $m, float $vo = 0.0, float $k = 1.0): array => self::tube($rep, $L * 0.34, $uMax, $W * 0.27 * $k, $W * 0.23 * $k, $m, $vo);
        foreach ([[90, 121], [64, 117], [42, 111], [24, 102], [12, 92]] as [$m, $a]) {
            $this->remplir($img, self::oeuf($rep, $L, $W, $m), $accent, $a);
            $this->remplir($img, $bouche($m), $accent, $a);
        }

        $sombre = $this->melanger($matiere, [12, 14, 50], 0.55);
        $clair = $this->melanger($this->melanger($matiere, [255, 255, 255], 0.3), $accent, 0.12);
        $lum = [-0.07 * $W, -0.08 * $W];

        // Embouchure (sous le corps), puis corps avec dégradé de volume.
        for ($i = 0; $i < 5; ++$i) {
            $k = 1 - $i * 0.17;
            $this->remplir($img, $bouche(0, -$i * $W * 0.012, $k), $this->melanger($sombre, $clair, $i / 5));
        }
        for ($i = 0; $i < 10; ++$i) {
            $k = 1 - $i * 0.085;
            $pts = self::oeuf($rep, $L * $k, $W * $k, 0, $lum[0] * $i / 2.2, $lum[1] * $i / 2.2);
            $this->remplir($img, $pts, $this->melanger($sombre, $clair, ($i / 9) ** 1.2));
        }
        // Reflet spéculaire.
        $this->remplir($img, self::oeuf($rep, $L * 0.22, $W * 0.12, 0, -$L * 0.18, -$W * 0.3), [255, 255, 255], 98);

        // Contours néon.
        $this->contour($img, self::oeuf($rep, $L, $W), $accent, 7);
        $this->contour($img, self::tube($rep, $L * 0.47, $uMax, $W * 0.27 * 0.9, $W * 0.23, 0), $accent, 5);
        $this->contour($img, self::oeuf($rep, $L * 0.985, $W * 0.985, 0, 0, 0), [255, 255, 255], 1, 90);

        // Évent de l'embouchure.
        $this->remplir($img, self::tube($rep, $L * 0.5 + $L * 0.1, $L * 0.5 + $L * 0.19, $W * 0.13, $W * 0.13, 0), [10, 8, 30]);

        // Trous de jeu : rangées à l'intérieur du corps.
        $trousPos = [];
        $rangees = $nTrous <= 6 ? 1 : ($nTrous <= 12 ? 2 : 3);
        $reste = $nTrous;
        for ($r = 0; $r < $rangees; ++$r) {
            $nb = (int) ceil($reste / ($rangees - $r));
            $reste -= $nb;
            $v = $rangees === 1 ? 0.0 : (($r / ($rangees - 1)) - 0.5) * $W * 0.5;
            $v *= $rangees === 3 ? 1.05 : 1.0;
            for ($i = 0; $i < $nb; ++$i) {
                $u = $nb === 1 ? 0.0 : (-0.27 + 0.5 * $i / ($nb - 1)) * $L;
                $u += ($r % 2) * $L * 0.025;
                $rayon = $W * (($i + $r) % 2 === 0 ? 0.062 : 0.046) * min(1.0, 7 / max($nb, 5) + 0.35);
                $trousPos[] = [$u, $v, $rayon];
            }
        }
        foreach ($trousPos as [$u, $v, $rayon]) {
            [$x, $y] = $this->global($rep, $u, $v);
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 3.6), (int) ($rayon * 3.6), $this->col($img, $accent, 92));
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 2.2), (int) ($rayon * 2.2), $this->col($img, [8, 6, 26]));
            imagesetthickness($img, 5);
            imageellipse($img, (int) $x, (int) $y, (int) ($rayon * 2.2), (int) ($rayon * 2.2), $this->col($img, $accent));
            imagesetthickness($img, 2);
            imageellipse($img, (int) $x, (int) $y, (int) ($rayon * 2.2), (int) ($rayon * 2.2), $this->col($img, [255, 255, 255], 20));
            imagesetthickness($img, 1);
        }

        // Runes gravées, placées sans chevaucher les trous.
        $nRunes = $rng->getInt(3, 6);
        $posees = [];
        for ($essai = 0; $essai < 80 && \count($posees) < $nRunes; ++$essai) {
            $u = $rng->getFloat(-0.4, 0.3) * $L;
            $v = $rng->getFloat(-0.4, 0.4) * $W;
            if (($u / ($L * 0.5)) ** 2 + ($v / ($W * 0.5)) ** 2 > 0.5) {
                continue;
            }
            $taille = $W * $rng->getFloat(0.06, 0.085);
            $libre = true;
            foreach ($trousPos as [$tu, $tv, $tr]) {
                $libre = $libre && hypot($u - $tu, $v - $tv) > $tr * 2.0 + $taille * 1.8;
            }
            foreach ($posees as [$pu, $pv]) {
                $libre = $libre && hypot($u - $pu, $v - $pv) > $taille * 3.6;
            }
            if ($libre) {
                $posees[] = [$u, $v];
                $this->rune($img, $rep, $rng, $u, $v, $taille, $sec);
            }
        }

        // Circuits lumineux.
        $this->circuits($img, $rep, $rng, $L, $W, $accent, $rng->getInt(2, 4), $trousPos);

        return [[$cx, $cy, $W * 0.62], [$cx + ($L / 2 + $L * 0.1) * $rep[2], $cy + ($L / 2 + $L * 0.1) * $rep[3], $W * 0.28]];
    }

    // ---------------------------------------------------------------- pipeau

    private function pipeau(\GdImage $img, Randomizer $rng, array $accent, array $sec, array $matiere, float $sc, int $nTrous): array
    {
        $s = self::TAILLE;
        $L = 1.0 * $s * min($sc, 1.1) * 0.95;
        $w = 0.072 * $s * (0.9 + 0.1 * $sc);
        $wPied = $w * 1.3;
        $cx = $s * $rng->getFloat(0.47, 0.53);
        $cy = $s * $rng->getFloat(0.42, 0.48);
        $theta = deg2rad(-$rng->getInt(30, 52));
        $rep = $this->repere($cx, $cy, $theta);
        $largeur = static fn (float $u): float => $wPied + ($w - $wPied) * (($u + $L / 2) / $L);
        $uBec = $L * 0.33;

        // Sol et aura le long du tube.
        $this->lueurSol($img, $cx, $s * 0.82, $s * 0.28, $accent);
        $centres = [];
        for ($i = 0; $i <= 14; ++$i) {
            [$x, $y] = $this->global($rep, -$L / 2 + $L * $i / 14, 0);
            $centres[] = [$x, $y];
        }
        $this->aura($img, $centres, $accent, 0.9);

        // Halo du tube.
        foreach ([[70, 120], [48, 115], [30, 108], [16, 98], [8, 88]] as [$m, $a]) {
            $this->remplir($img, self::tube($rep, -$L / 2, $L / 2, $wPied, $w * 0.8, $m), $accent, $a);
        }

        $sombre = $this->melanger($matiere, [12, 14, 50], 0.55);
        $clair = $this->melanger($this->melanger($matiere, [255, 255, 255], 0.3), $accent, 0.12);
        // Corps du tube (dégradé : bandes plus claires vers la lumière).
        for ($i = 0; $i < 8; ++$i) {
            $k = 1 - $i * 0.11;
            $this->remplir($img, self::tube($rep, -$L / 2, $uBec, $wPied * $k, $w * $k, 0, -$i * $w * 0.035), $this->melanger($sombre, $clair, ($i / 7) ** 1.1));
        }
        // Bec (plus clair, plus étroit, taillé en biseau).
        $this->remplir($img, self::tube($rep, $uBec, $L / 2, $w, $w * 0.78, 0), $this->melanger($clair, [255, 255, 255], 0.25));
        $this->remplir($img, self::tube($rep, $uBec + $L * 0.02, $L / 2 - $L * 0.03, $w * 0.6, $w * 0.4, 0, -$w * 0.1), [255, 255, 255], 100);
        $this->contour($img, self::tube($rep, -$L / 2, $uBec, $wPied, $w, 0), $accent, 7);
        $this->contour($img, self::tube($rep, $uBec, $L / 2, $w, $w * 0.78, 0), $accent, 6);
        // Fenêtre (lumière) du bec.
        $this->remplir($img, self::tube($rep, $uBec - $L * 0.01, $uBec + $L * 0.055, $w * 0.48, $w * 0.48, 0), [8, 6, 26]);
        $this->contour($img, self::tube($rep, $uBec - $L * 0.01, $uBec + $L * 0.055, $w * 0.48, $w * 0.48, 0), $sec, 4);

        // Trous alignés : un groupe de 3 puis un autre, avec un espace central.
        $uHaut = $uBec - $L * 0.1;
        $uBas = -$L * 0.4;
        $pas = ($uHaut - $uBas) / max($nTrous, 2);
        $trousPos = [];
        for ($i = 0; $i < $nTrous; ++$i) {
            $u = $uHaut - $i * $pas - ($i >= 3 ? $pas * 0.35 : 0.0);
            $trousPos[] = [$u, 0.0, $largeur($u) * 0.2];
        }
        foreach ($trousPos as [$u, $v, $rayon]) {
            [$x, $y] = $this->global($rep, $u, $v);
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 3.6), (int) ($rayon * 3.6), $this->col($img, $accent, 92));
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 2.2), (int) ($rayon * 2.2), $this->col($img, [8, 6, 26]));
            imagesetthickness($img, 4);
            imageellipse($img, (int) $x, (int) $y, (int) ($rayon * 2.2), (int) ($rayon * 2.2), $this->col($img, $accent));
            imagesetthickness($img, 1);
        }

        // Lignes de circuit néon de part et d'autre des trous.
        foreach ([-1, 1] as $cote) {
            $pts = [];
            $u = -$L * 0.46;
            while ($u < $uBec - $L * 0.03) {
                $pts[] = [$u, $cote * $largeur($u) * 0.34];
                $u += $L * $rng->getFloat(0.05, 0.12);
                $pts[] = [$u, $cote * $largeur($u) * $rng->getFloat(0.3, 0.38)];
            }
            $this->polyligne($img, $rep, $pts, $sec, 5);
            foreach ($pts as $i => [$pu, $pv]) {
                if ($i % 3 === 0) {
                    [$x, $y] = $this->global($rep, $pu, $pv);
                    imagefilledellipse($img, (int) $x, (int) $y, 16, 16, $this->col($img, [255, 255, 255]));
                }
            }
        }

        // Bagues métalliques dorées (entre les trous et aux extrémités).
        $bagues = [$uBec - $L * 0.008, ($trousPos[min(2, $nTrous - 1)][0] + $trousPos[min(3, $nTrous - 1)][0]) / 2, -$L * 0.485];
        foreach ($bagues as $ub) {
            $a = $ub - $L * 0.012;
            $b = $ub + $L * 0.012;
            $or = [255, 200, 90];
            $this->remplir($img, self::tube($rep, $a, $b, $largeur($a) * 1.16, $largeur($b) * 1.16, 14), $or, 115);
            $this->remplir($img, self::tube($rep, $a, $b, $largeur($a) * 1.12, $largeur($b) * 1.12, 0), [150, 100, 25]);
            $this->remplir($img, self::tube($rep, $a, $b, $largeur($a) * 0.9, $largeur($b) * 0.9, 0, -$w * 0.1), $or);
            $this->remplir($img, self::tube($rep, $a, $b, $largeur($a) * 0.3, $largeur($b) * 0.3, 0, -$w * 0.3), [255, 245, 200]);
        }

        // Rune gravée près du pied.
        $this->rune($img, $rep, $rng, -$L * 0.455, 0.0, $w * 0.085, $sec, false);

        return array_map(static fn (array $c): array => [$c[0], $c[1], $w * 1.5], $centres);
    }

    // ---------------------------------------------------------------- éléments communs

    /** Repère local (centre, rotation) -> coordonnées globales. @return array{float, float, float, float} */
    private function repere(float $cx, float $cy, float $theta): array
    {
        return [$cx, $cy, cos($theta), sin($theta)];
    }

    /** @return array{float, float} */
    private function global(array $rep, float $u, float $v): array
    {
        return [$rep[0] + $u * $rep[2] - $v * $rep[3], $rep[1] + $u * $rep[3] + $v * $rep[2]];
    }

    /**
     * Contour en forme d'œuf (goutte arrondie, plus étroite côté embouchure, u > 0).
     *
     * @return list<array{float, float}>
     */
    private static function oeuf(array $rep, float $L, float $W, float $marge = 0, float $gx = 0, float $gy = 0): array
    {
        $pts = [];
        for ($i = 0; $i < 120; ++$i) {
            $t = 2 * M_PI * $i / 120;
            $u = ($L / 2 + $marge) * cos($t);
            $v = ($W / 2 + $marge) * sin($t) * (1 - 0.3 * cos($t));
            $pts[] = [
                $rep[0] + ($u + $gx) * $rep[2] - ($v + $gy) * $rep[3],
                $rep[1] + ($u + $gx) * $rep[3] + ($v + $gy) * $rep[2],
            ];
        }

        return $pts;
    }

    /**
     * Tube (trapèze) de u0 à u1, de largeurs w0 et w1, éventuellement élargi de $marge.
     *
     * @return list<array{float, float}>
     */
    private static function tube(array $rep, float $u0, float $u1, float $w0, float $w1, float $marge, float $vDecal = 0.0): array
    {
        $coins = [
            [$u0 - $marge, -$w0 / 2 - $marge + $vDecal],
            [$u1 + $marge, -$w1 / 2 - $marge + $vDecal],
            [$u1 + $marge, $w1 / 2 + $marge + $vDecal],
            [$u0 - $marge, $w0 / 2 + $marge + $vDecal],
        ];

        return array_map(
            static fn (array $p): array => [$rep[0] + $p[0] * $rep[2] - $p[1] * $rep[3], $rep[1] + $p[0] * $rep[3] + $p[1] * $rep[2]],
            $coins,
        );
    }

    /** @param list<array{float, float}> $pts */
    private function remplir(\GdImage $img, array $pts, array $couleur, int $alpha = 0): void
    {
        imagefilledpolygon($img, array_merge(...array_map(static fn (array $p): array => [(int) $p[0], (int) $p[1]], $pts)), $this->col($img, $couleur, $alpha));
    }

    /** Contour néon : halo épais très transparent, trait coloré puis cœur clair. */
    private function contour(\GdImage $img, array $pts, array $couleur, int $epaisseur, int $alphaCoeur = 40): void
    {
        $plat = array_merge(...array_map(static fn (array $p): array => [(int) $p[0], (int) $p[1]], $pts));
        if ($epaisseur > 1) {
            imagesetthickness($img, $epaisseur * 3);
            imagepolygon($img, $plat, $this->col($img, $couleur, 100));
            imagesetthickness($img, $epaisseur);
            imagepolygon($img, $plat, $this->col($img, $couleur, 20));
        }
        imagesetthickness($img, max(2, (int) ($epaisseur / 2)));
        imagepolygon($img, $plat, $this->col($img, $epaisseur > 1 ? $this->melanger($couleur, [255, 255, 255], 0.6) : $couleur, $alphaCoeur));
        imagesetthickness($img, 1);
    }

    /** @param list<array{float, float}> $pointsLocaux */
    private function polyligne(\GdImage $img, array $rep, array $pointsLocaux, array $couleur, int $epaisseur): void
    {
        $pts = array_map(fn (array $p): array => $this->global($rep, $p[0], $p[1]), $pointsLocaux);
        for ($i = 1; $i < \count($pts); ++$i) {
            imagesetthickness($img, $epaisseur * 3);
            imageline($img, (int) $pts[$i - 1][0], (int) $pts[$i - 1][1], (int) $pts[$i][0], (int) $pts[$i][1], $this->col($img, $couleur, 96));
            imagesetthickness($img, $epaisseur);
            imageline($img, (int) $pts[$i - 1][0], (int) $pts[$i - 1][1], (int) $pts[$i][0], (int) $pts[$i][1], $this->col($img, $this->melanger($couleur, [255, 255, 255], 0.4), 10));
        }
        imagesetthickness($img, 1);
    }

    /** Rune : une hampe et quelques branches, avec halo. */
    private function rune(\GdImage $img, array $rep, Randomizer $rng, float $u, float $v, float $t, array $couleur, bool $halo = true): void
    {
        $ancres = [[-1, -1], [1, -1], [-1, 0], [1, 0], [-1, 1], [1, 1], [0, -1], [0, 1], [0, 0]];
        $traits = [[[0, -1], [0, 1]]];
        for ($i = $rng->getInt(2, 4); $i > 0; --$i) {
            $traits[] = [$ancres[$rng->getInt(0, 8)], $ancres[$rng->getInt(0, 8)]];
        }
        foreach ($traits as [$a, $b]) {
            if ($a === $b) {
                continue;
            }
            $this->polyligne($img, $rep, [[$u + $a[0] * $t, $v + $a[1] * $t * 1.5], [$u + $b[0] * $t, $v + $b[1] * $t * 1.5]], $couleur, $halo ? 7 : 6);
        }
    }

    /**
     * Circuits : marches aléatoires à angles droits ou à 45°, restant dans le corps, avec noeuds.
     *
     * @param list<array{float, float, float}> $trous
     */
    private function circuits(\GdImage $img, array $rep, Randomizer $rng, float $L, float $W, array $couleur, int $nb, array $trous): void
    {
        for ($c = 0; $c < $nb; ++$c) {
            $u = $rng->getFloat(-0.35, 0.3) * $L;
            $v = $rng->getFloat(-0.3, 0.3) * $W;
            $dir = $rng->getInt(0, 7);
            $pts = [[$u, $v]];
            for ($k = 0; $k < 5; ++$k) {
                $dir = ($dir + $rng->getInt(-1, 1) + 8) % 8;
                $pas = $L * $rng->getFloat(0.04, 0.09);
                $nu = $u + $pas * cos($dir * M_PI / 4);
                $nv = $v + $pas * sin($dir * M_PI / 4);
                $dedans = ($nu / ($L * 0.5)) ** 2 + ($nv / ($W * 0.5)) ** 2 < 0.52;
                foreach ($trous as [$tu, $tv, $tr]) {
                    $dedans = $dedans && hypot($nu - $tu, $nv - $tv) > $tr * 2.6;
                }
                if (!$dedans) {
                    break;
                }
                [$u, $v] = [$nu, $nv];
                $pts[] = [$u, $v];
            }
            if (\count($pts) > 1) {
                $this->polyligne($img, $rep, $pts, $couleur, 5);
                [$x, $y] = $this->global($rep, $u, $v);
                imagefilledellipse($img, (int) $x, (int) $y, 22, 22, $this->col($img, $couleur, 90));
                imagefilledellipse($img, (int) $x, (int) $y, 11, 11, $this->col($img, [255, 255, 255]));
            }
        }
    }

    /** Lueur douce autour de points (cercles très transparents superposés). */
    private function aura(\GdImage $img, array $centres, array $couleur, float $force = 1.0): void
    {
        foreach ([300, 240, 190, 145, 105, 70] as $i => $rayon) {
            foreach ($centres as [$x, $y]) {
                imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 2 * $force), (int) ($rayon * 2 * $force), $this->col($img, $couleur, 121 - (int) ($i * 1.2)));
            }
        }
    }

    private function lueurSol(\GdImage $img, float $x, float $y, float $rayon, array $couleur): void
    {
        foreach ([1.0, 0.8, 0.6, 0.4, 0.22] as $k) {
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($rayon * 2 * $k), (int) ($rayon * 0.28 * $k), $this->col($img, $couleur, 100));
        }
    }

    /** Étincelles magiques en étoile à quatre branches et poussières lumineuses. */
    /** @param list<array{float, float, float}> $exclusions zones (x, y, rayon) à ne pas recouvrir */
    private function etincelles(\GdImage $img, Randomizer $rng, array $accent, array $sec, array $exclusions): void
    {
        $nb = $rng->getInt(24, 44);
        for ($i = 0; $i < $nb; ++$i) {
            $x = $rng->getFloat(0.06, 0.94) * self::TAILLE;
            $y = $rng->getFloat(0.06, 0.88) * self::TAILLE;
            foreach ($exclusions as [$ex, $ey, $er]) {
                if (hypot($x - $ex, $y - $ey) < $er) {
                    continue 2;
                }
            }
            $r = $rng->getFloat(10, 44) * (($i % 5 === 0) ? 1.7 : 1.0);
            $couleur = [$accent, $sec, [255, 255, 255]][$i % 3];
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($r * 4.4), (int) ($r * 4.4), $this->col($img, $couleur, 123));
            imagefilledellipse($img, (int) $x, (int) $y, (int) ($r * 2.6), (int) ($r * 2.6), $this->col($img, $couleur, 114));
            $pts = [];
            foreach ([[0, -1], [0.16, -0.16], [1, 0], [0.16, 0.16], [0, 1], [-0.16, 0.16], [-1, 0], [-0.16, -0.16]] as [$dx, $dy]) {
                $pts[] = (int) ($x + $dx * $r);
                $pts[] = (int) ($y + $dy * $r);
            }
            imagefilledpolygon($img, $pts, $this->col($img, $this->melanger($couleur, [255, 255, 255], 0.7)));
        }
    }

    // ---------------------------------------------------------------- couleurs

    /** @param array{int, int, int} $c */
    private function col(\GdImage $img, array $c, int $alpha = 0): int
    {
        return (int) imagecolorallocatealpha($img, $c[0], $c[1], $c[2], max(0, min(127, $alpha)));
    }

    /**
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     *
     * @return array{int, int, int}
     */
    private function melanger(array $a, array $b, float $t): array
    {
        $t = max(0.0, min(1.0, $t));

        return [
            (int) round($a[0] + ($b[0] - $a[0]) * $t),
            (int) round($a[1] + ($b[1] - $a[1]) * $t),
            (int) round($a[2] + ($b[2] - $a[2]) * $t),
        ];
    }
}
