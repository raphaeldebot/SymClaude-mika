<?php

declare(strict_types=1);

namespace App\Factory;

use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Dessine, avec GD uniquement, l'illustration WebP (version v5) d'un ocarina ou d'un pipeau, vue du dessus,
 * dans l'identité visuelle « Sylphéa » (ADR 0006) : plateau de bois sombre à fibres très discrètes sous une
 * lumière douce (fond vert profond #141813 vers jade #253D30, vignettage), instrument éclairé depuis le
 * haut à gauche. Il s'agit d'illustrations de démonstration dessinées par programme : ce ne sont pas des
 * photographies de produits réels.
 *
 * Techniques (GD ne produit pas de vraie photo : le réalisme vient de l'accumulation de passes) :
 * - volume par empilement de formes décalées vers la lumière (dégradé en 36 à 40 paliers) et lumière
 *   réfléchie sur le bord opposé ;
 * - reflets spéculaires doux (empilements d'ellipses translucides), plus ou moins forts selon la matière ;
 * - ombre portée floue et ombre de contact, dessinées en basse résolution puis floutées (flou gaussien) ;
 * - matières : veinage fin et cernes du bois, mouchetures et craquelures de l'émail, accumulation de glaçure
 *   sur le bord ombré, brossage du laiton ; liseré d'occlusion qui détache l'instrument du plateau ;
 * - formes : ocarinas doubles et triples à plusieurs chambres, pipeau à bec et bagues de laiton ;
 * - dessin en 2x (1800 px) puis réduction à 900 px (suréchantillonnage), grain fin ajouté en dernier.
 *
 * Même cadrage, même éclairage et même niveau de détail pour toutes les images. Le rendu est
 * déterministe : la graine dérive du nom du produit (inclinaison, nombre de trous, veinage, teinte légère
 * de la matière, direction des fibres du plateau, position de la lumière). Les images ne sont pas versionnées
 * (`public/uploads/` est ignoré par git). Le nom de fichier porte la version du rendu (voir nomFichier()) :
 * un nouveau rendu ne remplace jamais un ancien fichier.
 *
 * @phpstan-type Couleur array{int, int, int}
 * @phpstan-type Repere array{float, float, float, float}
 * @phpstan-type Points list<array{float, float}>
 */
final class IllustrationInstrumentGenerator
{
    /** Version du rendu, intégrée au nom de fichier (les versions précédentes restent sur le disque). */
    public const VERSION = 'v5';

    private const TAILLE_FINALE = 900;
    private const TAILLE = 1800; // rendu en 2x
    private const TAILLE_FOND = 300; // fond et ombres en basse résolution (puis agrandis)
    private const QUALITE_WEBP = 88;

    /** Palette Sylphéa. */
    private const FOND = [20, 24, 19];
    private const JADE = [37, 61, 48];
    private const IVOIRE = [244, 238, 224];
    private const OMBRE = [8, 10, 7];
    private const PLATEAU = [92, 64, 44];

    /** Direction de la lumière (haut à gauche, un peu de dessus), vecteur unitaire. */
    private const LUMIERE = [-0.62, -0.78];

    /**
     * Matières reconnues dans le nom : couleur du corps et nature (bois, email, metal, mat, terre).
     *
     * @var array<string, array{Couleur, string}>
     */
    private const MATIERES = [
        'buis' => [[214, 176, 108], 'bois'],
        'érable' => [[198, 148, 94], 'bois'],
        'erable' => [[198, 148, 94], 'bois'],
        'olivier' => [[150, 130, 70], 'bois'],
        'poirier' => [[176, 112, 74], 'bois'],
        'bois de rose' => [[158, 78, 72], 'bois'],
        'porcelaine' => [[232, 226, 212], 'email'],
        'laiton' => [[200, 158, 80], 'metal'],
        'résine' => [[74, 68, 62], 'mat'],
        'resine' => [[74, 68, 62], 'mat'],
        'plastique' => [[178, 96, 72], 'mat'],
        'terre cuite' => [[170, 98, 64], 'terre'],
        'céramique' => [[186, 148, 108], 'email'],
        'ceramique' => [[186, 148, 108], 'email'],
        'os' => [[226, 214, 190], 'mat'],
    ];

    /** Brillance (intensité des reflets spéculaires) selon la nature de la matière. */
    private const BRILLANCE = ['bois' => 0.55, 'email' => 1.0, 'metal' => 0.9, 'mat' => 0.4, 'terre' => 0.12];

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/products')]
        private readonly string $dossier,
    ) {
    }

    /** @return string nom du fichier WebP créé dans le dossier des images produits */
    public function generer(string $nom): string
    {
        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0o775, true) && !is_dir($this->dossier)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier « %s ».', $this->dossier));
        }

        $fichier = self::nomFichier($nom);
        $image = $this->dessiner($nom);
        if (!imagewebp($image, $this->dossier.'/'.$fichier, self::QUALITE_WEBP)) {
            throw new \RuntimeException(\sprintf('Impossible d\'écrire l\'image « %s » (GD sans support WebP ?).', $fichier));
        }

        return $fichier;
    }

    /** Nom du fichier d'une illustration pour un nom de produit et une version du rendu (v5 par défaut ; v4 pour reconnaître l'ancien rendu). */
    public static function nomFichier(string $nom, string $version = self::VERSION): string
    {
        return substr(md5('illustration-'.$version.'|'.$nom), 0, 12).'.webp';
    }

    /** Dessine l'illustration complète (image carrée de TAILLE_FINALE px). */
    public function dessiner(string $nom): \GdImage
    {
        $minuscule = mb_strtolower($nom);
        $rng = new Randomizer(new Mt19937(crc32($nom)));
        $estPipeau = str_contains($minuscule, 'pipeau');

        $echelle = $this->echelle($minuscule, $estPipeau) * $rng->getFloat(0.97, 1.03);
        [$matiere, $nature] = $this->matiere($minuscule, $rng);
        $trous = preg_match('/(\d+)\s*trous/u', $minuscule, $m) === 1 ? (int) $m[1] : $rng->getInt(6, 12);
        $matiere = $this->teinter($matiere, $rng);
        $decor = $this->decor($nom);

        if ($estPipeau) {
            $img = $this->pipeau($rng, $matiere, $nature, $echelle, $trous, $decor);
        } else {
            $chambres = str_contains($minuscule, 'triple') ? 3 : (str_contains($minuscule, 'double') ? 2 : 1);
            $img = $this->ocarina($rng, $matiere, $nature, $echelle, $trous, $chambres, $decor);
        }

        $final = imagecreatetruecolor(self::TAILLE_FINALE, self::TAILLE_FINALE);
        imagecopyresampled($final, $img, 0, 0, 0, 0, self::TAILLE_FINALE, self::TAILLE_FINALE, self::TAILLE, self::TAILLE);
        $this->grain($final, $rng);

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

    /** @return array{Couleur, string} couleur du corps et nature de la matière */
    private function matiere(string $nom, Randomizer $rng): array
    {
        foreach (self::MATIERES as $mot => $matiere) {
            if (str_contains($nom, $mot)) {
                return $matiere;
            }
        }

        // Matière non reconnue : terre brune sourde, légèrement variable.
        return [$this->melanger([176, 132, 99], self::JADE, 0.25 + $rng->getFloat(0, 0.2)), 'mat'];
    }

    /**
     * Légère variation de teinte de la matière d'un produit à l'autre (deux pièces du même nom de matière
     * ne sont jamais exactement de la même couleur), plafonnée à quelques pour cent.
     *
     * @param Couleur $matiere
     *
     * @return Couleur
     */
    private function teinter(array $matiere, Randomizer $rng): array
    {
        $cible = [$rng->getInt(60, 220), $rng->getInt(60, 200), $rng->getInt(50, 180)];

        return $this->melanger($matiere, $cible, $rng->getFloat(0.0, 0.07));
    }

    /**
     * Paramètres du plateau et de la lumière, tirés d'une graine distincte de celle de l'instrument
     * (ils ne changent donc pas le dessin de l'objet).
     *
     * @return array{lumX: float, lumY: float, fibres: float, teinte: float}
     */
    private function decor(string $nom): array
    {
        $rng = new Randomizer(new Mt19937(crc32('decor|'.$nom)));

        return [
            'lumX' => $rng->getFloat(0.34, 0.5),
            'lumY' => $rng->getFloat(0.22, 0.36),
            'fibres' => $rng->getFloat(-0.5, 0.5),
            'teinte' => $rng->getFloat(0.14, 0.26),
        ];
    }

    // ---------------------------------------------------------------- fond et ombres

    /**
     * Plateau de bois sombre (fibres très discrètes), lumière large venant du haut à gauche et vignettage doux,
     * puis ombres portées de l'instrument ; le tout est calculé en basse résolution (flou gaussien) puis agrandi
     * à la taille de travail.
     *
     * @param list<Points>                                                      $silhouettes contours de l'instrument en coordonnées de travail
     * @param array{lumX: float, lumY: float, fibres: float, teinte: float} $decor
     */
    private function fond(array $silhouettes, array $decor): \GdImage
    {
        $n = self::TAILLE_FOND;
        $petit = imagecreatetruecolor($n, $n);
        imagealphablending($petit, true);
        $ca = cos($decor['fibres']);
        $sa = sin($decor['fibres']);
        for ($y = 0; $y < $n; ++$y) {
            $ny = $y / $n;
            for ($x = 0; $x < $n; ++$x) {
                $nx = $x / $n;
                $lumiere = max(0.0, 1.0 - hypot($nx - $decor['lumX'], $ny - $decor['lumY']) / 1.0) ** 1.7;
                $c = $this->melanger(self::FOND, self::JADE, min(1.0, $lumiere * 1.05));
                // Fibres du plateau : stries fines et ondulées, très peu contrastées.
                $fibre = sin(($ny * $ca - $nx * $sa) * 120 + sin(($nx * $ca + $ny * $sa) * 8) * 2.4);
                $c = $this->melanger($c, self::PLATEAU, $decor['teinte'] + 0.07 * $fibre);
                $vignette = min(1.0, hypot($nx - 0.5, $ny - 0.5) / 0.74) ** 2.4;
                $c = $this->melanger($c, self::OMBRE, $vignette * 0.42);
                imagesetpixel($petit, $x, $y, ($c[0] << 16) | ($c[1] << 8) | $c[2]);
            }
        }

        // Ombre portée large puis ombre de contact serrée, chacune adoucie par un flou gaussien.
        $this->ombre($petit, $silhouettes, 16.0, 54.0, 50, 10);
        $this->ombre($petit, $silhouettes, 4.0, 13.0, 34, 3);

        $img = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagecopyresampled($img, $petit, 0, 0, 0, 0, self::TAILLE, self::TAILLE, $n, $n);
        imagealphablending($img, true);

        return $img;
    }

    /** @param list<Points> $silhouettes */
    private function ombre(\GdImage $petit, array $silhouettes, float $dx, float $dy, int $alpha, int $passes): void
    {
        $k = self::TAILLE_FOND / self::TAILLE;
        foreach ($silhouettes as $pts) {
            $plat = array_merge(...array_map(static fn (array $p): array => [(int) round(($p[0] + $dx) * $k), (int) round(($p[1] + $dy) * $k)], $pts));
            imagefilledpolygon($petit, $plat, $this->col(self::OMBRE, 127 - $alpha, $petit));
        }
        for ($i = 0; $i < $passes; ++$i) {
            imagefilter($petit, IMG_FILTER_GAUSSIAN_BLUR);
        }
    }

    /** Grain fin (pellicule) : tuile de bruit très translucide appliquée sur l'image réduite. */
    private function grain(\GdImage $img, Randomizer $rng): void
    {
        $t = 256;
        $tuile = imagecreatetruecolor($t, $t);
        imagealphablending($tuile, false);
        imagesavealpha($tuile, true);
        for ($y = 0; $y < $t; ++$y) {
            for ($x = 0; $x < $t; ++$x) {
                $clair = $rng->getInt(0, 1) === 1;
                $c = $clair ? 255 : 0;
                imagesetpixel($tuile, $x, $y, (int) imagecolorallocatealpha($tuile, $c, $c, $c, $rng->getInt(121, 127)));
            }
        }
        imagealphablending($img, true);
        imagesettile($img, $tuile);
        imagefilledrectangle($img, 0, 0, self::TAILLE_FINALE - 1, self::TAILLE_FINALE - 1, IMG_COLOR_TILED);
    }

    // ---------------------------------------------------------------- ocarina

    /**
     * @param Couleur                                                           $matiere
     * @param int                                                               $chambres 1 (simple), 2 (double) ou 3 (triple)
     * @param array{lumX: float, lumY: float, fibres: float, teinte: float} $decor
     */
    private function ocarina(Randomizer $rng, array $matiere, string $nature, float $sc, int $nTrous, int $chambres, array $decor): \GdImage
    {
        $s = self::TAILLE;
        $multi = $chambres > 1;
        $sc = 0.92 + ($sc - 1.0) * 0.45; // écarts de taille atténués : l'instrument doit toujours tenir dans le cadre
        $L = 0.54 * $s * $sc * ($multi ? 0.98 : 1.0);
        $W = 0.40 * $s * $sc * ($multi ? 1.0 : 1.0);
        $cx = $s * $rng->getFloat(0.47, 0.53);
        $cy = $s * $rng->getFloat(0.46, 0.50);
        $theta = deg2rad($rng->getInt(-28, 28));
        $rep = $this->repere($cx, $cy, $theta);
        $uMax = $L / 2 + $L * 0.27;
        $wBouche = $W * 0.3;

        // Chambres supplémentaires (ocarinas doubles et triples) : corps plus petits, décalés en travers de l'axe.
        $annexes = [];
        if ($chambres === 2) {
            $annexes[] = [-0.04, 0.34, 0.7];
        } elseif ($chambres === 3) {
            $annexes[] = [-0.04, 0.36, 0.68];
            $annexes[] = [-0.04, -0.36, 0.68];
        }

        $silhouettes = [self::oeuf($rep, $L, $W), self::tube($rep, $L * 0.34, $uMax, $wBouche, $W * 0.26, 0)];
        foreach ($annexes as [$du, $dv, $k]) {
            $silhouettes[] = self::oeuf($this->repereDecale($rep, $du * $L, $dv * $W), $L * $k, $W * $k);
        }
        $img = $this->fond($silhouettes, $decor);
        [$lu, $lv] = $this->lumiereLocale($rep);
        $gloss = self::BRILLANCE[$nature];
        $sombre = $this->tonSombre($matiere);
        $clair = $this->melanger($matiere, self::IVOIRE, 0.22);

        // Embouchure (sous le corps) : tube arrondi au bout, ombré comme un cylindre.
        $nb = 30;
        for ($i = 0; $i < $nb; ++$i) {
            $t = $i / ($nb - 1);
            $k = 1 - 0.86 * $t;
            $decal = $lv * (1 - $k) * $wBouche * 0.3;
            $pts = self::tubeArrondi($rep, $L * 0.34, $uMax, $wBouche * $k, $W * 0.26 * $k, $decal);
            $this->remplir($img, $pts, $this->degrade($sombre, $matiere, $clair, $t ** 1.1));
        }
        $this->veines($img, $rng, $rep, $nature, $L * 0.34, $uMax, $wBouche, $W * 0.26, 14, $matiere);
        $this->reflet($img, $rep, ($L * 0.34 + $uMax) / 2, $lv * $wBouche * 0.2, ($uMax - $L * 0.34) * 0.36, $wBouche * 0.07, $gloss);

        // Chambres annexes d'abord (elles passent derrière le corps principal), avec quelques trous de jeu.
        foreach ($annexes as [$du, $dv, $k]) {
            $repA = $this->repereDecale($rep, $du * $L, $dv * $W);
            $this->volumeOeuf($img, $repA, $L * $k, $W * $k, $matiere, $sombre, $clair);
            $this->reflet($img, $repA, $lu * $L * $k * 0.17, $lv * $W * $k * 0.27, $L * $k * 0.22, $W * $k * 0.085, $gloss);
            for ($i = 0; $i < 3; ++$i) {
                $this->trou($img, $repA, (-0.2 + 0.2 * $i) * $L * $k, 0.0, $W * $k * 0.05, $matiere);
            }
        }

        // Corps : lumière réfléchie sur le bord opposé à la lumière, puis paliers vers le point le plus éclairé.
        $this->volumeOeuf($img, $rep, $L, $W, $matiere, $sombre, $clair);

        $this->texture($img, $rng, $rep, $nature, $matiere, $L, $W, 'ocarina');
        if ($nature === 'email') {
            $this->craquelures($img, $rng, $rep, $L, $W, $sombre);
        }

        // Reflets du vernis (sous les trous) : large et doux, puis point chaud.
        $this->reflet($img, $rep, $lu * $L * 0.17, $lv * $W * 0.27, $L * 0.22, $W * 0.085, $gloss);
        $this->reflet($img, $rep, $lu * $L * 0.2, $lv * $W * 0.3, $L * 0.07, $W * 0.032, $gloss * 1.2, 5);

        // Trous de jeu : rangées à l'intérieur du corps.
        $trousPos = [];
        $rangees = $nTrous <= 6 ? 1 : ($nTrous <= 12 ? 2 : 3);
        $reste = $nTrous;
        for ($r = 0; $r < $rangees; ++$r) {
            $nbTrous = (int) ceil($reste / ($rangees - $r));
            $reste -= $nbTrous;
            $v = $rangees === 1 ? 0.0 : (($r / ($rangees - 1)) - 0.5) * $W * 0.5;
            $v *= $rangees === 3 ? 1.05 : 1.0;
            for ($i = 0; $i < $nbTrous; ++$i) {
                $u = $nbTrous === 1 ? 0.0 : (-0.27 + 0.5 * $i / ($nbTrous - 1)) * $L;
                $u += ($r % 2) * $L * 0.025;
                $rayon = $W * (($i + $r) % 2 === 0 ? 0.062 : 0.046) * min(1.0, 7 / max($nbTrous, 5) + 0.35);
                $trousPos[] = [$u, $v, $rayon];
            }
        }
        foreach ($trousPos as [$u, $v, $rayon]) {
            $this->trou($img, $rep, $u, $v, $rayon, $matiere);
        }

        // Évent de l'embouchure : fente arrondie, bord inférieur éclairé.
        $this->remplir($img, self::ellipse($rep, $L * 0.6, $W * 0.012, $L * 0.034, $W * 0.052), $this->melanger($matiere, self::IVOIRE, 0.35), 70);
        $this->remplir($img, self::ellipse($rep, $L * 0.6, 0.0, $L * 0.03, $W * 0.045), $this->melanger(self::OMBRE, $matiere, 0.06));

        return $img;
    }

    // ---------------------------------------------------------------- pipeau

    /**
     * @param Couleur                                                           $matiere
     * @param array{lumX: float, lumY: float, fibres: float, teinte: float} $decor
     */
    private function pipeau(Randomizer $rng, array $matiere, string $nature, float $sc, int $nTrous, array $decor): \GdImage
    {
        $s = self::TAILLE;
        $L = $s * min($sc, 1.1) * 0.9;
        $w = 0.088 * $s * (0.9 + 0.1 * $sc);
        $wPied = $w * 1.3;
        $cx = $s * $rng->getFloat(0.48, 0.52);
        $cy = $s * $rng->getFloat(0.46, 0.50);
        $theta = deg2rad(-$rng->getInt(30, 50));
        $rep = $this->repere($cx, $cy, $theta);
        $largeur = static fn (float $u): float => $wPied + ($w - $wPied) * (($u + $L / 2) / $L);
        $uBec = $L * 0.33;

        $silhouettes = [self::tube($rep, -$L / 2, $uBec, $wPied, $w, 0), self::tube($rep, $uBec, $L / 2, $w, $w * 0.78, 0)];
        $img = $this->fond($silhouettes, $decor);
        [, $lv] = $this->lumiereLocale($rep);
        $gloss = self::BRILLANCE[$nature];
        $sombre = $this->tonSombre($matiere);
        $clair = $this->melanger($matiere, self::IVOIRE, 0.22);

        // Corps du tube : cylindre ombré, dégradé en travers.
        $nb = 34;
        for ($i = 0; $i < $nb; ++$i) {
            $t = $i / ($nb - 1);
            $k = 1 - 0.9 * $t;
            $decal = $lv * (1 - $k) * $w * 0.45;
            $this->remplir($img, self::tube($rep, -$L / 2, $uBec, $wPied * $k, $w * $k, 0, $decal), $this->degrade($sombre, $matiere, $clair, $t ** 1.1));
        }
        // Bec : même matière, légèrement plus clair et plus étroit.
        $nbBec = 20;
        for ($i = 0; $i < $nbBec; ++$i) {
            $t = $i / ($nbBec - 1);
            $k = 1 - 0.88 * $t;
            $decal = $lv * (1 - $k) * $w * 0.45;
            $this->remplir($img, self::tube($rep, $uBec, $L / 2, $w * $k, $w * 0.78 * $k, 0, $decal), $this->degrade($sombre, $this->melanger($matiere, self::IVOIRE, 0.07), $clair, $t ** 1.1));
        }
        $this->contour($img, self::tube($rep, -$L / 2, $uBec, $wPied * 0.99, $w * 0.99, 0), $this->melanger($sombre, self::OMBRE, 0.5), 96, 5);
        $this->contour($img, self::tube($rep, $uBec, $L / 2, $w * 0.99, $w * 0.78 * 0.99, 0), $this->melanger($sombre, self::OMBRE, 0.5), 96, 5);
        $this->veines($img, $rng, $rep, $nature, -$L / 2, $L / 2, $wPied, $w * 0.78, 16, $matiere);
        $this->texture($img, $rng, $rep, $nature, $matiere, $L, $w, 'pipeau');

        // Fenêtre du bec : ouverture sombre, biseau éclairé (le « labium »).
        $this->remplir($img, self::ellipse($rep, $uBec + $L * 0.022, $w * 0.02, $L * 0.036, $w * 0.27), $this->melanger($matiere, self::IVOIRE, 0.35), 70);
        $this->remplir($img, self::ellipse($rep, $uBec + $L * 0.02, 0.0, $L * 0.032, $w * 0.24), $this->melanger(self::OMBRE, $matiere, 0.06));

        // Reflets du vernis (sous les trous) : bande lumineuse du côté éclairé, rappel doux de l'autre côté.
        $this->refletTube($img, $rep, -$L * 0.47, $uBec - $L * 0.04, $wPied, $w, $lv * 0.27, $gloss);
        $this->refletTube($img, $rep, $uBec + $L * 0.01, $L / 2 - $L * 0.02, $w * 0.9, $w * 0.7, $lv * 0.27, $gloss * 0.8);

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
            $this->trou($img, $rep, $u, $v, $rayon, $matiere);
        }

        // Bagues de laiton : cylindres ombrés (entre les trous et aux extrémités).
        $bagues = [$uBec - $L * 0.008, ($trousPos[min(2, $nTrous - 1)][0] + $trousPos[min(3, $nTrous - 1)][0]) / 2, -$L * 0.485];
        foreach ($bagues as $ub) {
            $a = $ub - $L * 0.012;
            $b = $ub + $L * 0.012;
            $laiton = $this->melanger([190, 140, 62], [120, 82, 32], 0.2);
            $ombreLaiton = $this->tonSombre($laiton);
            $clairLaiton = $this->melanger($laiton, self::IVOIRE, 0.3);
            for ($i = 0; $i < 12; ++$i) {
                $t = $i / 11;
                $k = 1.14 - 0.9 * $t * 0.9;
                $this->remplir($img, self::tube($rep, $a, $b, $largeur($a) * $k, $largeur($b) * $k, 0, $lv * (1.14 - $k) * $w * 0.3), $this->degrade($ombreLaiton, $laiton, $clairLaiton, $t));
            }
        }

        return $img;
    }

    // ---------------------------------------------------------------- volumes

    /**
     * Volume d'un corps en forme d'œuf : fond ombré (lumière réfléchie par le plateau), paliers vers le point le plus
     * éclairé, accumulation de matière sombre sur le bord opposé à la lumière et liseré d'occlusion.
     *
     * @param Repere  $rep
     * @param Couleur $matiere
     * @param Couleur $sombre
     * @param Couleur $clair
     */
    private function volumeOeuf(\GdImage $img, array $rep, float $L, float $W, array $matiere, array $sombre, array $clair): void
    {
        $this->remplir($img, self::oeuf($rep, $L, $W), $this->melanger($this->melanger($matiere, self::JADE, 0.3), self::OMBRE, 0.62));
        $nb = 42;
        for ($i = 0; $i < $nb; ++$i) {
            $t = ($i + 1) / $nb;
            $k = 0.992 - 0.85 * $t ** 0.92;
            $dec = (1 - $k) * $W * 0.24;
            $pts = self::decaler(self::oeuf($rep, $L * $k, $W * $k), self::LUMIERE[0] * $dec, self::LUMIERE[1] * $dec);
            $this->remplir($img, $pts, $this->degrade($sombre, $matiere, $clair, $t ** 1.15));
        }
        $this->contour($img, self::oeuf($rep, $L * 0.995, $W * 0.995), $this->melanger($sombre, self::OMBRE, 0.5), 96, 5);
    }

    /**
     * Liseré fin et sombre le long d'un contour (occlusion ambiante) : détache l'objet du plateau.
     *
     * @param Points  $pts
     * @param Couleur $couleur
     */
    private function contour(\GdImage $img, array $pts, array $couleur, int $alpha, int $epaisseur): void
    {
        imagesetthickness($img, $epaisseur);
        imagepolygon($img, array_merge(...array_map(static fn (array $p): array => [(int) round($p[0]), (int) round($p[1])], $pts)), $this->col($couleur, $alpha, $img));
        imagesetthickness($img, 1);
    }

    /**
     * Repère déplacé de ($du, $dv) dans le repère local (même orientation).
     *
     * @param Repere $rep
     *
     * @return Repere
     */
    private function repereDecale(array $rep, float $du, float $dv): array
    {
        [$x, $y] = $this->global($rep, $du, $dv);

        return [$x, $y, $rep[2], $rep[3]];
    }

    /**
     * Craquelures de l'émail : fins réseaux de traits sombres et courts dans le corps (jamais sur toute la surface).
     *
     * @param Repere  $rep
     * @param Couleur $sombre
     */
    private function craquelures(\GdImage $img, Randomizer $rng, array $rep, float $L, float $W, array $sombre): void
    {
        for ($j = 0; $j < 22; ++$j) {
            $ang = $rng->getFloat(0, 6.283);
            $rayon = sqrt($rng->getFloat(0, 0.7));
            $u = cos($ang) * $rayon * $L * 0.42;
            $v = sin($ang) * $rayon * $W * 0.42;
            $dir = $rng->getFloat(0, 6.283);
            $pts = [[$u, $v]];
            for ($k = 0; $k < 5; ++$k) {
                $dir += $rng->getFloat(-0.6, 0.6);
                $u += cos($dir) * $L * 0.018;
                $v += sin($dir) * $L * 0.018;
                $pts[] = [$u, $v];
            }
            $this->polyligne($img, $rep, $pts, $sombre, 1, $rng->getInt(112, 120));
        }
    }

    // ---------------------------------------------------------------- matières

    /**
     * Texture de la matière sur le corps : cernes et variation de teinte du bois, mouchetures de la céramique.
     *
     * @param Repere  $rep
     * @param Couleur $matiere
     */
    private function texture(\GdImage $img, Randomizer $rng, array $rep, string $nature, array $matiere, float $L, float $W, string $forme): void
    {
        $sombre = $this->melanger($matiere, self::OMBRE, 0.55);
        $clair = $this->melanger($matiere, self::IVOIRE, 0.35);

        if ($forme === 'ocarina' && $nature === 'bois') {
            // Veinage en méridiens (bois tourné) : arcs d'une pointe à l'autre, avec de légères ondulations.
            for ($j = 0; $j < 46; ++$j) {
                $sv = $rng->getFloat(-0.94, 0.94);
                $phase = $rng->getFloat(0, 6.28);
                $couleur = $rng->getInt(0, 3) === 0 ? $clair : $sombre;
                $alpha = $rng->getInt(98, 116);
                $pts = [];
                for ($k = 0; $k <= 36; ++$k) {
                    $t = M_PI * $k / 36;
                    $v = $sv * ($W / 2) * sin($t) * (1 - 0.3 * cos($t)) + sin($t * 5 + $phase) * $W * 0.006 * sin($t);
                    $pts[] = [($L / 2) * 0.985 * cos($t), $v];
                }
                $this->polyligne($img, $rep, $pts, $couleur, $rng->getInt(2, 4), $alpha);
            }
        }

        // Variations de teinte douces (taches allongées, très translucides), plus marquées pour la céramique.
        $nb = $nature === 'bois' ? 7 : 9;
        for ($j = 0; $j < $nb; ++$j) {
            $a = $L * $rng->getFloat(0.08, 0.2);
            $b = $W * $rng->getFloat(0.05, 0.11);
            $cu = $rng->getFloat(-0.25, 0.25) * $L;
            $cv = $rng->getFloat(-0.2, 0.2) * ($forme === 'ocarina' ? $W : $W * 0.6);
            $couleur = $rng->getInt(0, 1) === 0 ? $sombre : $clair;
            for ($i = 0; $i < 4; ++$i) {
                $k = 1 - $i * 0.22;
                $this->remplir($img, self::ellipse($rep, $cu, $cv, $a * $k, $b * $k), $couleur, 124);
            }
        }

        if ($nature === 'email' || $nature === 'terre') {
            // Mouchetures fines de l'émail ou de la terre (petits points sombres et clairs).
            for ($j = 0; $j < 150; ++$j) {
                $ang = $rng->getFloat(0, 6.283);
                $rayon = sqrt($rng->getFloat(0, 0.8));
                $u = cos($ang) * $rayon * $L * 0.5;
                $v = sin($ang) * $rayon * $W * ($forme === 'ocarina' ? 0.5 : 0.35);
                [$x, $y] = $this->global($rep, $u, $v);
                $d = $rng->getInt(3, 7);
                imagefilledellipse($img, (int) $x, (int) $y, $d, $d, $this->col($rng->getInt(0, 1) === 0 ? $sombre : $clair, $rng->getInt(104, 118), $img));
            }
        }
    }

    /**
     * Veinage d'un tube (fils du bois parallèles à l'axe, qui suivent la conicité), brossage du laiton.
     *
     * @param Repere  $rep
     * @param Couleur $matiere
     */
    private function veines(\GdImage $img, Randomizer $rng, array $rep, string $nature, float $u0, float $u1, float $w0, float $w1, int $nb, array $matiere): void
    {
        if ($nature !== 'bois' && $nature !== 'metal') {
            return;
        }
        $sombre = $this->melanger($matiere, self::OMBRE, 0.55);
        $clair = $this->melanger($matiere, self::IVOIRE, 0.35);
        for ($j = 0; $j < $nb; ++$j) {
            $sv = $rng->getFloat(-0.92, 0.92);
            $phase = $rng->getFloat(0, 6.28);
            $freq = $rng->getFloat(2.0, 5.0);
            $pts = [];
            for ($k = 0; $k <= 28; ++$k) {
                $f = $k / 28;
                $w = $w0 + ($w1 - $w0) * $f;
                $pts[] = [$u0 + ($u1 - $u0) * $f, $sv * $w / 2 + sin($f * $freq * M_PI + $phase) * $w * 0.012];
            }
            $couleur = $rng->getInt(0, 3) === 0 ? $clair : $sombre;
            $this->polyligne($img, $rep, $pts, $couleur, $rng->getInt(2, 4), $rng->getInt(92, 112));
        }
        // Pores : petits traits sombres courts dans le fil du bois.
        for ($j = 0; $j < $nb * 5; ++$j) {
            $f = $rng->getFloat(0.02, 0.9);
            $w = $w0 + ($w1 - $w0) * $f;
            $v = $rng->getFloat(-0.9, 0.9) * $w / 2;
            $u = $u0 + ($u1 - $u0) * $f;
            $this->polyligne($img, $rep, [[$u, $v], [$u + ($u1 - $u0) * $rng->getFloat(0.015, 0.05), $v]], $sombre, 2, $rng->getInt(96, 112));
        }
    }

    /**
     * Reflet spéculaire doux : empilement d'ellipses translucides, plus opaque au centre.
     *
     * @param Repere $rep
     */
    private function reflet(\GdImage $img, array $rep, float $cu, float $cv, float $a, float $b, float $brillance, int $paliers = 12): void
    {
        $opacite = (int) round(10 * $brillance);
        for ($i = 0; $i < $paliers; ++$i) {
            $k = 1 - $i / $paliers * 0.9;
            $this->remplir($img, self::ellipse($rep, $cu, $cv, $a * $k, $b * $k), self::IVOIRE, 127 - $opacite);
        }
    }

    /**
     * Bande lumineuse le long d'un tube (côté éclairé) et rappel de lumière verte du côté opposé.
     *
     * @param Repere $rep
     */
    private function refletTube(\GdImage $img, array $rep, float $u0, float $u1, float $w0, float $w1, float $posV, float $brillance): void
    {
        $opacite = (int) round(12 * $brillance);
        for ($i = 0; $i < 8; ++$i) {
            $k = 0.34 - $i * 0.036;
            $this->remplir($img, self::tube($rep, $u0, $u1, $w0 * $k, $w1 * $k, 0, $posV * (($w0 + $w1) / 2)), self::IVOIRE, 127 - $opacite);
        }
        $opposeV = -$posV * 1.7;
        for ($i = 0; $i < 4; ++$i) {
            $k = 0.12 - $i * 0.025;
            $this->remplir($img, self::tube($rep, $u0, $u1, $w0 * $k, $w1 * $k, 0, $opposeV * (($w0 + $w1) / 2) * 0.5), $this->melanger(self::JADE, self::IVOIRE, 0.45), 127 - (int) round(6 * max(0.3, $brillance)));
        }
    }

    /**
     * Trou de jeu : ombre ambiante, lèvre éclairée en bas à droite, cavité sombre et paroi interne.
     *
     * @param Repere  $rep
     * @param Couleur $matiere
     */
    private function trou(\GdImage $img, array $rep, float $u, float $v, float $rayon, array $matiere): void
    {
        [$x, $y] = $this->global($rep, $u, $v);
        $x = (int) $x;
        $y = (int) $y;
        $r = $rayon;
        $ombre = $this->melanger($matiere, self::OMBRE, 0.75);
        foreach ([2.9, 2.6, 2.3] as $f) {
            imagefilledellipse($img, $x, $y, (int) ($r * $f), (int) ($r * $f), $this->col($ombre, 118, $img));
        }
        imagefilledellipse($img, (int) ($x + $r * 0.12), (int) ($y + $r * 0.14), (int) ($r * 2.45), (int) ($r * 2.45), $this->col($this->melanger($matiere, self::IVOIRE, 0.5), 96, $img));
        imagefilledellipse($img, $x, $y, (int) ($r * 2.2), (int) ($r * 2.2), $this->col($this->melanger($matiere, self::OMBRE, 0.82), 0, $img));
        imagefilledellipse($img, (int) ($x + $r * 0.1), (int) ($y + $r * 0.12), (int) ($r * 1.95), (int) ($r * 1.95), $this->col($this->melanger($matiere, self::OMBRE, 0.62), 30, $img));
        imagefilledellipse($img, (int) ($x - $r * 0.07), (int) ($y - $r * 0.08), (int) ($r * 1.7), (int) ($r * 1.7), $this->col(self::OMBRE, 0, $img));
    }

    // ---------------------------------------------------------------- géométrie

    /**
     * Repère local (centre, rotation) -> coordonnées globales.
     *
     * @return Repere
     */
    private function repere(float $cx, float $cy, float $theta): array
    {
        return [$cx, $cy, cos($theta), sin($theta)];
    }

    /**
     * Composantes de la lumière dans le repère local (le long de l'axe, et en travers).
     *
     * @param Repere $rep
     *
     * @return array{float, float}
     */
    private function lumiereLocale(array $rep): array
    {
        [$lx, $ly] = self::LUMIERE;

        return [$lx * $rep[2] + $ly * $rep[3], -$lx * $rep[3] + $ly * $rep[2]];
    }

    /**
     * @param Repere $rep
     *
     * @return array{float, float}
     */
    private function global(array $rep, float $u, float $v): array
    {
        return [$rep[0] + $u * $rep[2] - $v * $rep[3], $rep[1] + $u * $rep[3] + $v * $rep[2]];
    }

    /**
     * Contour en forme d'œuf (goutte arrondie, plus étroite côté embouchure, u > 0).
     *
     * @param Repere $rep
     *
     * @return Points
     */
    private static function oeuf(array $rep, float $L, float $W): array
    {
        $pts = [];
        for ($i = 0; $i < 160; ++$i) {
            $t = 2 * M_PI * $i / 160;
            $u = ($L / 2) * cos($t);
            $v = ($W / 2) * sin($t) * (1 - 0.3 * cos($t));
            $pts[] = [$rep[0] + $u * $rep[2] - $v * $rep[3], $rep[1] + $u * $rep[3] + $v * $rep[2]];
        }

        return $pts;
    }

    /**
     * Ellipse en coordonnées locales (centre cu/cv, demi-axes a le long de l'axe et b en travers).
     *
     * @param Repere $rep
     *
     * @return Points
     */
    private static function ellipse(array $rep, float $cu, float $cv, float $a, float $b): array
    {
        $pts = [];
        for ($i = 0; $i < 48; ++$i) {
            $t = 2 * M_PI * $i / 48;
            $u = $cu + $a * cos($t);
            $v = $cv + $b * sin($t);
            $pts[] = [$rep[0] + $u * $rep[2] - $v * $rep[3], $rep[1] + $u * $rep[3] + $v * $rep[2]];
        }

        return $pts;
    }

    /**
     * @param Points $pts
     *
     * @return Points
     */
    private static function decaler(array $pts, float $dx, float $dy): array
    {
        return array_map(static fn (array $p): array => [$p[0] + $dx, $p[1] + $dy], $pts);
    }

    /**
     * Tube (trapèze) de u0 à u1, de largeurs w0 et w1, éventuellement élargi de $marge.
     *
     * @param Repere $rep
     *
     * @return Points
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

    /**
     * Tube dont l'extrémité (u1) est arrondie en demi-cercle.
     *
     * @param Repere $rep
     *
     * @return Points
     */
    private static function tubeArrondi(array $rep, float $u0, float $u1, float $w0, float $w1, float $vDecal): array
    {
        $local = [[$u0, -$w0 / 2 + $vDecal]];
        $rayon = $w1 / 2;
        $centre = $u1 - $rayon;
        for ($i = 0; $i <= 16; ++$i) {
            $a = -M_PI / 2 + M_PI * $i / 16;
            $local[] = [$centre + $rayon * cos($a), $vDecal + $rayon * sin($a)];
        }
        $local[] = [$u0, $w0 / 2 + $vDecal];

        return array_map(
            static fn (array $p): array => [$rep[0] + $p[0] * $rep[2] - $p[1] * $rep[3], $rep[1] + $p[0] * $rep[3] + $p[1] * $rep[2]],
            $local,
        );
    }

    // ---------------------------------------------------------------- dessin

    /**
     * @param Points  $pts
     * @param Couleur $couleur
     */
    private function remplir(\GdImage $img, array $pts, array $couleur, int $alpha = 0): void
    {
        imagefilledpolygon($img, array_merge(...array_map(static fn (array $p): array => [(int) round($p[0]), (int) round($p[1])], $pts)), $this->col($couleur, $alpha, $img));
    }

    /**
     * @param Repere                    $rep
     * @param list<array{float, float}> $pointsLocaux
     * @param Couleur                   $couleur
     */
    private function polyligne(\GdImage $img, array $rep, array $pointsLocaux, array $couleur, int $epaisseur, int $alpha): void
    {
        $pts = array_map(fn (array $p): array => $this->global($rep, $p[0], $p[1]), $pointsLocaux);
        imagesetthickness($img, $epaisseur);
        for ($i = 1; $i < \count($pts); ++$i) {
            imageline($img, (int) $pts[$i - 1][0], (int) $pts[$i - 1][1], (int) $pts[$i][0], (int) $pts[$i][1], $this->col($couleur, $alpha, $img));
        }
        imagesetthickness($img, 1);
    }

    // ---------------------------------------------------------------- couleurs

    /**
     * Ton d'ombre d'une matière : sombre, légèrement verdi par la lumière ambiante du fond.
     *
     * @param Couleur $matiere
     *
     * @return Couleur
     */
    private function tonSombre(array $matiere): array
    {
        return $this->melanger($this->melanger($matiere, self::OMBRE, 0.72), self::JADE, 0.1);
    }

    /**
     * Dégradé à trois repères (ombre, ton moyen, lumière) : $t de 0 à 1.
     *
     * @param Couleur $sombre
     * @param Couleur $moyen
     * @param Couleur $clair
     *
     * @return Couleur
     */
    private function degrade(array $sombre, array $moyen, array $clair, float $t): array
    {
        return $t < 0.55
            ? $this->melanger($sombre, $moyen, $t / 0.55)
            : $this->melanger($moyen, $clair, ($t - 0.55) / 0.45);
    }

    /** @param Couleur $c */
    private function col(array $c, int $alpha, \GdImage $img): int
    {
        return (int) imagecolorallocatealpha($img, $c[0], $c[1], $c[2], max(0, min(127, $alpha)));
    }

    /**
     * @param Couleur $a
     * @param Couleur $b
     *
     * @return Couleur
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
