<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Calcule le slug depuis le nom à la création s'il est vide ; jamais recalculé ensuite (URL stables).
 */
#[AsEntityListener(event: Events::prePersist, entity: Category::class)]
final class CategorySlugListener
{
    public function __invoke(Category $category): void
    {
        if ('' !== $category->getSlug()) {
            return;
        }

        $category->setSlug(self::calculerSlug($category->getName()));
    }

    /** Slug calculé depuis un nom (utilisé aussi avant la validation du formulaire d'administration). */
    public static function calculerSlug(string $nom): string
    {
        return (new AsciiSlugger())->slug($nom)->lower()->toString();
    }
}
