<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Validation des contraintes d'attributs, sans base de données (UniqueEntity exclu). */
final class ValidationTest extends KernelTestCase
{
    /** @return list<string> */
    private function proprietesEnErreur(object $objet): array
    {
        self::bootKernel();
        /** @var ValidatorInterface $validateur */
        $validateur = self::getContainer()->get(ValidatorInterface::class);
        $proprietes = [];
        // validateProperty() évite les contraintes de classe UniqueEntity, qui interrogent la base.
        foreach (array_map(static fn (\ReflectionProperty $p): string => $p->getName(), (new \ReflectionObject($objet))->getProperties()) as $propriete) {
            foreach ($validateur->validateProperty($objet, $propriete) as $violation) {
                $proprietes[] = $violation->getPropertyPath();
            }
        }

        return $proprietes;
    }

    public function testProduitInvalide(): void
    {
        $erreurs = $this->proprietesEnErreur((new Product())->setPriceInCents(0)->setStock(-1));

        self::assertContains('category', $erreurs);
        self::assertContains('name', $erreurs);
        self::assertContains('description', $erreurs);
        self::assertContains('priceInCents', $erreurs);
        self::assertContains('stock', $erreurs);
    }

    public function testPrixTropEleve(): void
    {
        $produit = (new Product())->setPriceInCents(10_000_001);

        self::assertContains('priceInCents', $this->proprietesEnErreur($produit));
    }

    public function testSlugInvalide(): void
    {
        $categorie = (new Category())->setName('Ocarina')->setSlug('Pas Valide');

        self::assertContains('slug', $this->proprietesEnErreur($categorie));
    }

    public function testUtilisateurInvalide(): void
    {
        $erreurs = $this->proprietesEnErreur((new User())->setEmail('pas-un-email'));

        self::assertContains('email', $erreurs);
        self::assertContains('firstName', $erreurs);
        self::assertContains('lastName', $erreurs);
    }
}
