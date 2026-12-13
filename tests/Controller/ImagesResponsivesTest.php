<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Images responsives (srcset/sizes/dimensions), priorité LCP unique et absence du contrôleur d'exemple. */
final class ImagesResponsivesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return list<string> URL des pages affichant des cartes ou une fiche avec image */
    private function preparer(): array
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $categorie, 'stock' => 5, 'imageFilename' => 'flute.jpg']);
        $produit = ProductFactory::createOne(['category' => $categorie, 'stock' => 5, 'imageFilename' => 'flute.jpg']);

        return ['/', '/catalogue', '/produit/'.$produit->getId()];
    }

    public function testImagesDesCartesEtDeLaFicheOntSrcsetSizesEtDimensions(): void
    {
        $client = static::createClient();

        foreach ($this->preparer() as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();

            $images = $crawler->filter('.carte-media img, .fiche-visuel img');
            self::assertGreaterThan(0, $images->count(), "$url : des images de produit sont attendues.");

            $images->each(static function (Crawler $img) use ($url): void {
                foreach (['srcset', 'sizes', 'width', 'height'] as $attribut) {
                    self::assertNotNull($img->attr($attribut), "$url : l'attribut $attribut est requis sur les images de produit.");
                }
                self::assertStringContainsString('media/cache', (string) $img->attr('src'));
            });
        }
    }

    public function testAuPlusUneImageFetchpriorityHighParPage(): void
    {
        $client = static::createClient();

        foreach ($this->preparer() as $url) {
            $crawler = $client->request('GET', $url);

            self::assertLessThanOrEqual(1, $crawler->filter('img[fetchpriority="high"]')->count(), "$url : une seule image prioritaire (LCP) au plus.");
            self::assertCount(0, $crawler->filter('img[fetchpriority="high"][loading="lazy"]'), "$url : une image prioritaire ne doit pas être différée.");
        }

        $crawler = $client->request('GET', '/catalogue');
        self::assertCount(1, $crawler->filter('img[fetchpriority="high"]'), 'La première carte du catalogue est l\'image LCP.');
        self::assertSame('high', $crawler->filter('.carte-media img')->first()->attr('fetchpriority'));
        self::assertGreaterThan(0, $crawler->filter('.carte-media img[loading="lazy"][decoding="async"]')->count(), 'Les cartes hors écran sont chargées en différé.');
    }

    public function testControleurStimulusDExempleAbsent(): void
    {
        self::assertFileDoesNotExist(__DIR__.'/../../assets/controllers/hello_controller.js');
    }
}
