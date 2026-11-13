<?php

namespace Tests;

use App\Modules\Catalog\Infrastructure\Persistence\Product;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Catalog id for a product name as staff write it ("Dầu ủ", "Xịt"…).
     */
    protected function productId(string $name): int
    {
        Product::forget();

        return Product::resolve($name) ?? throw new \RuntimeException('Unknown product '.$name);
    }
}
