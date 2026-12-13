<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\Inscription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\PasswordStrength;
use Symfony\Component\Validator\Constraints\PasswordStrengthValidator;
use Symfony\Component\Validator\Validation;

/**
 * Documente le score RÉEL du validateur Symfony (PasswordStrengthValidator) sur une table de cas partagée
 * avec le JavaScript (tests/fixtures/mots-de-passe.json, voir assets/lib/entropie_mot_de_passe.js).
 * Si Symfony change sa formule lors d'une mise à jour, ce test échoue : il faut alors aligner le module JS.
 */
final class RobustesseMotDePasseTest extends TestCase
{
    /** @return iterable<string, array{array{nom: string, motDePasse: string, caracteres: int, octets: int, entropie: float, niveau: int}}> */
    public static function casProvider(): iterable
    {
        $table = json_decode((string) file_get_contents(__DIR__.'/../fixtures/mots-de-passe.json'), true, flags: \JSON_THROW_ON_ERROR);
        foreach ($table as $cas) {
            yield $cas['nom'] => [$cas];
        }
    }

    /** @param array{nom: string, motDePasse: string, caracteres: int, octets: int, entropie: float, niveau: int} $cas */
    #[DataProvider('casProvider')]
    public function testLeNiveauCorrespondAuValidateurSymfony(array $cas): void
    {
        self::assertSame($cas['niveau'], PasswordStrengthValidator::estimateStrength($cas['motDePasse']));
        self::assertSame($cas['caracteres'], mb_strlen($cas['motDePasse']));
        self::assertSame($cas['octets'], \strlen($cas['motDePasse']));
    }

    /** @param array{nom: string, motDePasse: string, caracteres: int, octets: int, entropie: float, niveau: int} $cas */
    #[DataProvider('casProvider')]
    public function testLEntropieDocumenteeCorrespondALaFormule(array $cas): void
    {
        self::assertEqualsWithDelta($cas['entropie'], $this->entropie($cas['motDePasse']), 0.001);
    }

    /** @param array{nom: string, motDePasse: string, caracteres: int, octets: int, entropie: float, niveau: int} $cas */
    #[DataProvider('casProvider')]
    public function testLAcceptationDuDtoSuitLaLongueurEtLeNiveau(array $cas): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $violations = $validateur->validateProperty(new Inscription(motDePasse: $cas['motDePasse']), 'motDePasse');

        $attendu = $cas['caracteres'] >= Inscription::MOT_DE_PASSE_MIN
            && $cas['caracteres'] <= Inscription::MOT_DE_PASSE_MAX
            && $cas['niveau'] >= PasswordStrength::STRENGTH_MEDIUM;

        self::assertSame($attendu, 0 === \count($violations), $cas['nom']);
    }

    /** Le module JS doit citer les mêmes pools et seuils que le validateur (garde contre une dérive silencieuse). */
    public function testLeModuleJsCiteLesMemesConstantes(): void
    {
        $js = (string) file_get_contents(__DIR__.'/../../assets/lib/entropie_mot_de_passe.js');
        foreach (['controle = 33', 'chiffre = 10', 'majuscule = 26', 'minuscule = 26', 'symbole = 33', 'autre = 128', '[120, NIVEAU_TRES_FORT]', '[100, NIVEAU_FORT]', '[80, NIVEAU_MOYEN]', '[60, NIVEAU_FAIBLE]'] as $fragment) {
            self::assertStringContainsString($fragment, $js);
        }
        self::assertSame(2, PasswordStrength::STRENGTH_MEDIUM);
    }

    /** Copie documentaire de la formule de PasswordStrengthValidator::estimateStrength() (qui ne renvoie que le niveau). */
    private function entropie(string $motDePasse): float
    {
        if ('' === $motDePasse) {
            return 0.0;
        }
        $octets = count_chars($motDePasse, 1);
        $distincts = \count($octets);
        $classes = [];
        foreach (array_keys($octets) as $octet) {
            $classes[match (true) {
                $octet < 32 || 127 === $octet => 'controle',
                $octet >= 48 && $octet <= 57 => 'chiffre',
                $octet >= 65 && $octet <= 90 => 'majuscule',
                $octet >= 97 && $octet <= 122 => 'minuscule',
                $octet >= 128 => 'autre',
                default => 'symbole',
            }] = true;
        }
        $tailles = ['controle' => 33, 'chiffre' => 10, 'majuscule' => 26, 'minuscule' => 26, 'autre' => 128, 'symbole' => 33];
        $pool = array_sum(array_intersect_key($tailles, $classes));

        return $distincts * log($pool, 2) + (\strlen($motDePasse) - $distincts) * log($distincts, 2);
    }
}
