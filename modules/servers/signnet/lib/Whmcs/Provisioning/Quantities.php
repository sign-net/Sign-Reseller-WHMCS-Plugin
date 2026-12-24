<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\Package;

/**
 * How many of each Sign.net item (documents, seats, templates, notarisations) something gives a
 * portal, by item code.
 */
final class Quantities
{
    /**
     * @return array<string, int>
     */
    public static function ofPackage(Package $package): array
    {
        $quantities = [];
        foreach ($package->items as $item) {
            $quantities[$item->itemCode] = $item->includedQty;
        }

        return $quantities;
    }

    /**
     * @return array<string, int>
     */
    public static function ofAddon(Addon $addon, int $quantity): array
    {
        $quantities = [];
        foreach ($addon->items as $item) {
            $quantities[$item->itemCode] = $item->grantedQty * $quantity;
        }

        return $quantities;
    }

    /**
     * @param array<string, int> $quantities
     * @param array<string, int> $added
     *
     * @return array<string, int>
     */
    public static function add(array $quantities, array $added): array
    {
        foreach ($added as $itemCode => $quantity) {
            $quantities[$itemCode] = ($quantities[$itemCode] ?? 0) + $quantity;
        }

        return $quantities;
    }

    /**
     * @param array<string, int> $quantities
     * @param array<string, int> $taken
     *
     * @return array<string, int>
     */
    public static function subtract(array $quantities, array $taken): array
    {
        return self::add($quantities, array_map(static fn (int $quantity): int => -$quantity, $taken));
    }
}
