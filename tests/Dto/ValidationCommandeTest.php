<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\ValidationCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Validation du formulaire de commande (aucune base de données). */
final class ValidationCommandeTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $surcharge
     */
    private function donnees(array $surcharge = []): ValidationCommande
    {
        return new ValidationCommande(...($surcharge + [
            'nomDestinataire' => 'Ada Lovelace',
            'ligne1' => '12 rue des Flûtes',
            'ligne2' => null,
            'codePostal' => '1000',
            'ville' => 'Bruxelles',
            'pays' => 'BE',
            'empreintePanier' => str_repeat('a', 64),
        ]));
    }

    /** @return array<string, list<string>> messages par chemin de propriété */
    private function violations(ValidationCommande $donnees): array
    {
        self::bootKernel();
        /** @var ValidatorInterface $validateur */
        $validateur = self::getContainer()->get(ValidatorInterface::class);
        $resultat = [];
        foreach ($validateur->validate($donnees) as $violation) {
            $resultat[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $resultat;
    }

    public function testDonneesValides(): void
    {
        self::assertSame([], $this->violations($this->donnees()), 'Une saisie complète et correcte doit être acceptée.');
    }

    public function testLeComplementEstFacultatif(): void
    {
        self::assertSame([], $this->violations($this->donnees(['ligne2' => null])));
        self::assertSame([], $this->violations($this->donnees(['ligne2' => 'Boîte 4'])));
    }

    public function testChampsVides(): void
    {
        $erreurs = $this->violations(new ValidationCommande());

        foreach (['nomDestinataire', 'ligne1', 'codePostal', 'ville', 'pays'] as $champ) {
            self::assertArrayHasKey($champ, $erreurs, \sprintf('Le champ « %s » vide doit être refusé.', $champ));
        }
        self::assertArrayNotHasKey('ligne2', $erreurs);
    }

    public function testChampsBlancsRefuses(): void
    {
        $erreurs = $this->violations($this->donnees([
            'nomDestinataire' => '   ',
            'ligne1' => "\t ",
            'codePostal' => '  ',
            'ville' => ' ',
        ]));

        foreach (['nomDestinataire', 'ligne1', 'codePostal', 'ville'] as $champ) {
            self::assertArrayHasKey($champ, $erreurs, \sprintf('Le champ « %s » composé d\'espaces doit être refusé.', $champ));
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function longueursMaximales(): iterable
    {
        yield 'nomDestinataire' => ['nomDestinataire', 200];
        yield 'ligne1' => ['ligne1', 255];
        yield 'ligne2' => ['ligne2', 255];
        yield 'ville' => ['ville', 100];
    }

    #[DataProvider('longueursMaximales')]
    public function testLongueurMaximale(string $champ, int $max): void
    {
        self::assertArrayNotHasKey($champ, $this->violations($this->donnees([$champ => str_repeat('x', $max)])), 'La longueur maximale exacte est admise.');
        self::assertArrayHasKey($champ, $this->violations($this->donnees([$champ => str_repeat('x', $max + 1)])), 'Un dépassement doit être refusé.');
    }

    public function testLongueurMaximaleDuCodePostal(): void
    {
        $erreurs = $this->violations($this->donnees(['codePostal' => str_repeat('1', 21)]));

        self::assertArrayHasKey('codePostal', $erreurs);
        self::assertContains('Le code postal ne peut pas dépasser 20 caractères.', $erreurs['codePostal']);
    }

    public function testEmpreinteDeMauvaiseLongueur(): void
    {
        foreach (['', str_repeat('a', 63), str_repeat('a', 65)] as $empreinte) {
            self::assertArrayHasKey('empreintePanier', $this->violations($this->donnees(['empreintePanier' => $empreinte])));
        }
    }

    public function testEmpreinteDe64Caracteres(): void
    {
        self::assertArrayNotHasKey('empreintePanier', $this->violations($this->donnees(['empreintePanier' => str_repeat('f', 64)])));
    }

    public function testPaysHorsListe(): void
    {
        $erreurs = $this->violations($this->donnees(['pays' => 'FR']));

        self::assertSame(['Nous ne livrons pas dans ce pays.'], $erreurs['pays']);
    }

    public function testPaysEnMinusculesRefuse(): void
    {
        self::assertArrayHasKey('pays', $this->violations($this->donnees(['pays' => 'be'])), 'Le code pays attendu est exactement « BE ».');
    }

    /** @return iterable<string, array{string}> */
    public static function codesPostauxInvalides(): iterable
    {
        yield 'trois chiffres' => ['100'];
        yield 'cinq chiffres' => ['10000'];
        yield 'lettres' => ['ABCD'];
        yield 'mélange' => ['10A0'];
    }

    #[DataProvider('codesPostauxInvalides')]
    public function testCodePostalBelgeInvalide(string $code): void
    {
        $erreurs = $this->violations($this->donnees(['codePostal' => $code]));

        self::assertArrayHasKey('codePostal', $erreurs, \sprintf('Le code postal « %s » doit être refusé.', $code));
        self::assertStringContainsString('exemple : 1000', $erreurs['codePostal'][0]);
    }

    public function testCodePostalBelgeValideMemeAvecEspaces(): void
    {
        self::assertSame([], $this->violations($this->donnees(['codePostal' => '1000'])));
        self::assertSame([], $this->violations($this->donnees(['codePostal' => ' 4000 '])));
    }

    public function testCodePostalNonVerifieSiLePaysEstInvalide(): void
    {
        $erreurs = $this->violations($this->donnees(['pays' => 'XX', 'codePostal' => 'ABCD']));

        self::assertArrayHasKey('pays', $erreurs);
        self::assertArrayNotHasKey('codePostal', $erreurs, 'Le format du code postal dépend du pays : sans pays valide, pas de contrôle de format.');
    }
}
