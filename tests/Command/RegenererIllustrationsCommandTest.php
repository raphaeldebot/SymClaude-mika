<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\RegenererIllustrationsCommand;
use App\Factory\CategoryFactory;
use App\Factory\IllustrationInstrumentGenerator;
use App\Factory\ProductFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande app:illustrations:regenerer : non destructive, simulation par défaut (base de test, dossier d'images temporaire). */
final class RegenererIllustrationsCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const NOM_DEMO = 'Pipeau soprano en do, buis, 8 trous';
    private const NOM_DEMO_2 = 'Ocarina alto en do, céramique émaillée, 12 trous';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/regenerer-test-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier.'/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        rmdir($this->dossier);
        parent::tearDown();
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function commande(string $environnement = 'test'): CommandTester
    {
        self::bootKernel();

        return new CommandTester(new RegenererIllustrationsCommand(
            $this->connexion(),
            new IllustrationInstrumentGenerator($this->dossier),
            $environnement,
        ));
    }

    /** @return array{demo: int|string, demo2: int|string, televerse: int|string, ancien: string, ancien2: string} */
    private function creerProduits(): array
    {
        $categorie = CategoryFactory::createOne();
        $ancien = IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO, 'v4');
        $ancien2 = IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO_2, 'v4');
        // Les anciens fichiers existent déjà dans le dossier d'images : ils doivent y rester.
        file_put_contents($this->dossier.'/'.$ancien, 'ancien-1');
        file_put_contents($this->dossier.'/'.$ancien2, 'ancien-2');

        $demo = ProductFactory::createOne(['category' => $categorie, 'name' => self::NOM_DEMO, 'imageFilename' => $ancien, 'priceInCents' => 2500, 'stock' => 7]);
        $demo2 = ProductFactory::createOne(['category' => $categorie, 'name' => self::NOM_DEMO_2, 'imageFilename' => $ancien2]);
        $televerse = ProductFactory::createOne(['category' => $categorie, 'name' => 'Pièce envoyée par l\'administration', 'imageFilename' => 'abcdef123456.webp']);

        return ['demo' => $demo->getId()->toRfc4122(), 'demo2' => $demo2->getId()->toRfc4122(), 'televerse' => $televerse->getId()->toRfc4122(), 'ancien' => $ancien, 'ancien2' => $ancien2];
    }

    /** @return array<string, mixed> */
    private function ligne(string $uuid): array
    {
        return $this->connexion()->fetchAssociative('SELECT * FROM product WHERE id = :id', ['id' => \Symfony\Component\Uid\Uuid::fromString($uuid)->toBinary()]) ?: [];
    }

    /** @return list<string> */
    private function fichiers(): array
    {
        $liste = array_map('basename', glob($this->dossier.'/*') ?: []);
        sort($liste);

        return $liste;
    }

    public function testLaSimulationEstLeComportementParDefautEtNEcritRien(): void
    {
        $ids = $this->creerProduits();
        $avant = [$this->ligne($ids['demo']), $this->ligne($ids['demo2']), $this->ligne($ids['televerse'])];
        $fichiersAvant = $this->fichiers();

        foreach ([[], ['--dry-run' => true]] as $options) {
            $test = $this->commande();
            self::assertSame(Command::SUCCESS, $test->execute($options));
            self::assertStringContainsString('2 produit(s) à régénérer', $test->getDisplay());
            self::assertStringContainsString('1 avec une autre image', $test->getDisplay());
            self::assertStringContainsString('Simulation', $test->getDisplay());
        }

        self::assertSame($avant, [$this->ligne($ids['demo']), $this->ligne($ids['demo2']), $this->ligne($ids['televerse'])], 'La simulation ne doit rien modifier en base.');
        self::assertSame($fichiersAvant, $this->fichiers(), 'La simulation ne doit écrire aucun fichier.');
    }

    public function testForceNeModifieQueImageFilenameDesProduitsDeDemo(): void
    {
        $ids = $this->creerProduits();
        $avantDemo = $this->ligne($ids['demo']);
        $avantTeleverse = $this->ligne($ids['televerse']);

        $test = $this->commande();
        self::assertSame(Command::SUCCESS, $test->execute(['--force' => true]));
        self::assertStringContainsString('2 produit(s) mis à jour', $test->getDisplay());

        $apres = $this->ligne($ids['demo']);
        $nouveau = IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO);
        self::assertSame($nouveau, $apres['image_filename']);
        $differences = array_keys(array_diff_assoc($avantDemo, $apres));
        self::assertSame(['image_filename'], $differences, 'Seul image_filename doit changer (pas même updated_at).');

        self::assertSame(IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO_2), $this->ligne($ids['demo2'])['image_filename']);
        self::assertSame($avantTeleverse, $this->ligne($ids['televerse']), 'Une image envoyée par l\'administration ne doit jamais être touchée.');
    }

    public function testLesAnciensFichiersSontConservesEtLesNouveauxEcrits(): void
    {
        $ids = $this->creerProduits();

        $this->commande()->execute(['--force' => true]);

        $fichiers = $this->fichiers();
        self::assertContains($ids['ancien'], $fichiers);
        self::assertContains($ids['ancien2'], $fichiers);
        self::assertSame('ancien-1', file_get_contents($this->dossier.'/'.$ids['ancien']), 'L\'ancien fichier doit rester intact.');
        self::assertContains(IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO), $fichiers);
        self::assertContains(IllustrationInstrumentGenerator::nomFichier(self::NOM_DEMO_2), $fichiers);
        self::assertCount(4, $fichiers);
    }

    public function testUneSecondeExecutionNeFaitRien(): void
    {
        $this->creerProduits();
        $this->commande()->execute(['--force' => true]);

        $test = $this->commande();
        $test->execute(['--force' => true]);

        self::assertStringContainsString('0 produit(s) à régénérer, 2 déjà au rendu v5', $test->getDisplay());
        self::assertStringContainsString('Rien à faire', $test->getDisplay());
    }

    /** @return iterable<string, array{string}> */
    public static function environnementsRefuses(): iterable
    {
        yield 'prod' => ['prod'];
        yield 'staging (hors liste blanche)' => ['staging'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('environnementsRefuses')]
    public function testForceEstRefuseHorsDevEtTest(string $environnement): void
    {
        $ids = $this->creerProduits();
        $avant = $this->ligne($ids['demo']);
        $fichiersAvant = $this->fichiers();

        $test = $this->commande($environnement);

        self::assertSame(Command::FAILURE, $test->execute(['--force' => true]));
        self::assertStringContainsString('réservée aux données de démonstration', $test->getDisplay());
        self::assertSame($avant, $this->ligne($ids['demo']));
        self::assertSame($fichiersAvant, $this->fichiers());
    }

    public function testLaSimulationResteAutoriseeHorsDevEtTest(): void
    {
        $this->creerProduits();

        $test = $this->commande('staging');

        self::assertSame(Command::SUCCESS, $test->execute([]));
        self::assertStringContainsString('Simulation', $test->getDisplay());
    }

    public function testForceEtDryRunSontIncompatibles(): void
    {
        $ids = $this->creerProduits();
        $avant = $this->ligne($ids['demo']);

        $test = $this->commande();

        self::assertSame(Command::INVALID, $test->execute(['--force' => true, '--dry-run' => true]));
        self::assertSame($avant, $this->ligne($ids['demo']));
    }

    public function testLaCommandeEstEnregistree(): void
    {
        self::bootKernel();

        self::assertTrue(self::getContainer()->get('console.command_loader')->has('app:illustrations:regenerer'));
    }
}
