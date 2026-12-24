<?php

declare(strict_types=1);

namespace WHMCS\Product;

use SignNet\Tests\Support\WhmcsFake;

/**
 * Stands in for WHMCS's product, which knows its name in each language (WhmcsFake::$productNames).
 */
final class Product
{
    public static function getProductName(int $productId, string $fallback = '', ?string $language = null): mixed
    {
        $names = WhmcsFake::$productNames;
        $name = array_key_exists($productId, $names) ? $names[$productId] : $fallback;

        return $name instanceof \Throwable ? throw $name : $name;
    }
}
