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

    public function testLeNomDeFichierPorteLaVersionV4(): void
    {
        $nom = 'Pipeau soprano en do, buis, 8 trous';
        $fichier = (new IllustrationInstrumentGenerator($this->dossier))->generer($nom);

        self::assertSame(substr(md5('illustration-v4|'.$nom), 0, 12).'.webp', $fichier);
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
