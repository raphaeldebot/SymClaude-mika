<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Category;
use App\EventListener\CategorySlugListener;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    public function testLeSlugEstCalculeSiVide(): void
    {
        $categorie = (new Category())->setName('Flûte à bec Été');
        (new CategorySlugListener())($categorie);

        self::assertSame('flute-a-bec-ete', $categorie->getSlug());
    }

    public function testLeSlugExistantEstConserve(): void
    {
        $categorie = (new Category())->setName('Ocarina')->setSlug('mon-slug');
        (new CategorySlugListener())($categorie);

        self::assertSame('mon-slug', $categorie->getSlug());
    }

    public function testUuidV7(): void
    {
        self::assertInstanceOf(\Symfony\Component\Uid\UuidV7::class, (new Category())->getId());
    }
}
