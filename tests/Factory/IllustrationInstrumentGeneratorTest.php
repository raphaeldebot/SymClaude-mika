<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Factory\IllustrationInstrumentGenerator;
use PHPUnit\Framework\TestCase;

final class IllustrationInstrumentGeneratorTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/illustrations-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier.'/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        if (is_dir($this->dossier)) {
            rmdir($this->dossier);
        }
    }

    public function testLeGenerateurProduitUnPngCarreValide(): void
    {
        $fichier = (new IllustrationInstrumentGenerator($this->dossier))->generer('Ocarina alto en do, céramique émaillée, 12 trous');
        self::assertStringEndsWith('.webp', $fichier);
        self::assertSame('image/webp', mime_content_type($this->dossier.'/'.$fichier));

        $infos = getimagesize($this->dossier.'/'.$fichier);
        self::assertIsArray($infos, 'Le fichier généré doit être une image lisible.');
        self::assertSame(IMAGETYPE_WEBP, $infos[2], 'L\'image doit être un WebP.');
        self::assertSame([900, 900], [$infos[0], $infos[1]], 'L\'image doit mesurer 900 x 900 px.');
    }

    public function testLeNomDeFichierPorteLaVersionV5EtNeCollisionnePasAvecLaV4(): void
    {
        $nom = 'Pipeau soprano en do, buis, 8 trous';
        $fichier = (new IllustrationInstrumentGenerator($this->dossier))->generer($nom);

        self::assertSame(substr(md5('illustration-v5|'.$nom), 0, 12).'.webp', $fichier);
        self::assertSame($fichier, IllustrationInstrumentGenerator::nomFichier($nom));
        self::assertSame(substr(md5('illustration-v4|'.$nom), 0, 12).'.webp', IllustrationInstrumentGenerator::nomFichier($nom, 'v4'));
        self::assertNotSame($fichier, IllustrationInstrumentGenerator::nomFichier($nom, 'v4'), 'Un nouveau rendu ne doit jamais écraser un ancien fichier.');
    }

    public function testLesVariationsDeFormeEtDeMatiereDonnentDesImagesDifferentes(): void
    {
        $generateur = new IllustrationInstrumentGenerator($this->dossier);
        $noms = [
            'Ocarina soprano en do, céramique émaillée, 10 trous',
            'Ocarina double en la, céramique émaillée, 12 trous',
            'Ocarina triple en do, céramique émaillée, 18 trous',
            'Ocarina soprano en fa, bois d\'érable, 12 trous',
            'Pipeau soprano en do, buis, 8 trous',
            'Pipeau soprano en do, poirier, 8 trous',
        ];
        $empreintes = [];
        foreach ($noms as $nom) {
            $empreintes[] = md5_file($this->dossier.'/'.$generateur->generer($nom));
        }

        self::assertCount(\count($noms), array_unique($empreintes), 'Chaque produit doit avoir une illustration distincte.');
    }

    public function testLeRenduRestePlausibleEtLeger(): void
    {
        $fichier = (new IllustrationInstrumentGenerator($this->dossier))->generer('Ocarina triple en do, céramique émaillée, 18 trous');
        $taille = filesize($this->dossier.'/'.$fichier);

        self::assertGreaterThan(20_000, $taille, 'Une image quasi vide est suspecte.');
        self::assertLessThan(400_000, $taille, 'L\'image source doit rester légère (WebP, qualité 88).');
    }

    public function testLePipeauEstAussiUnPngValide(): void
    {
        $fichier = (new IllustrationInstrumentGenerator($this->dossier))->generer('Pipeau soprano en do, buis, 8 trous');

        self::assertSame(IMAGETYPE_WEBP, getimagesize($this->dossier.'/'.$fichier)[2]);
    }

    public function testDeuxProduitsDifferentsDonnentDesImagesDifferentes(): void
    {
        $generateur = new IllustrationInstrumentGenerator($this->dossier);
        $a = $generateur->generer('Ocarina soprano en do, céramique émaillée, 10 trous');
        $b = $generateur->generer('Ocarina alto en do, céramique émaillée, 12 trous');

        self::assertNotSame($a, $b, 'Les noms de fichiers doivent différer.');
        self::assertNotSame(md5_file($this->dossier.'/'.$a), md5_file($this->dossier.'/'.$b), 'Les images doivent différer.');
    }

    public function testLeRenduEstDeterministe(): void
    {
        $generateur = new IllustrationInstrumentGenerator($this->dossier);
        $fichier = $generateur->generer('Pipeau alto en fa, érable, 8 trous');
        $premier = md5_file($this->dossier.'/'.$fichier);
        $generateur->generer('Pipeau alto en fa, érable, 8 trous');

        self::assertSame($premier, md5_file($this->dossier.'/'.$fichier), 'Un même nom doit toujours donner la même image.');
    }
}
