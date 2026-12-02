<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Montants en centimes (`int`), jamais de flottant.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => 'Ocarina soprano en do, céramique émaillée, 10 trous',
            'description' => 'Ocarina soprano accordé en do, en céramique émaillée, à dix trous.',
            'priceInCents' => 3900,
            'stock' => 10,
            'active' => true,
        ];
    }
}
