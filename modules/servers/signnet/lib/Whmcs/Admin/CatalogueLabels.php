<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin;

use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Support\Texts;

/**
 * How the plugin's pages, the addon's and the client area's, name billing cycles, items and WHMCS's products.
 */
final class CatalogueLabels
{
    public const CYCLES = [
        BillingCycle::MONTHLY => 'Monthly',
        BillingCycle::QUARTERLY => 'Quarterly',
        BillingCycle::BIANNUAL => 'Every 6 months',
        BillingCycle::ANNUAL => 'Annually',
        BillingCycle::ONE_TIME => 'One time',
    ];

    private const ITEMS = [
        ItemCode::DOCUMENTS => 'signnet_item_documents',
        ItemCode::SEATS => 'signnet_item_seats',
        ItemCode::TEMPLATES => 'signnet_item_templates',
        ItemCode::NOTARIZATIONS => 'signnet_item_notarisations',
    ];

    public static function cycle(string $billingCycle): string
    {
        return self::CYCLES[$billingCycle] ?? $billingCycle;
    }

    public static function item(string $itemCode, Texts $texts = new Texts()): string
    {
        return isset(self::ITEMS[$itemCode]) ? $texts->get(self::ITEMS[$itemCode]) : $itemCode;
    }

    /**
     * @param list<AssignedAddon> $addons
     *
     * @return string Such as "SEATS5 × 2, TAGS × 1".
     */
    public static function addons(array $addons): string
    {
        return implode(', ', array_map(
            static fn (AssignedAddon $addon): string => sprintf('%s × %d', $addon->code, $addon->quantity),
            $addons,
        ));
    }

    public static function product(int $productId, string $name): string
    {
        return sprintf('%s (#%d)', $name, $productId);
    }

    /**
     * @param array<int, string> $products Id => name.
     */
    public static function products(array $products): string
    {
        return implode(', ', array_map([self::class, 'product'], array_keys($products), $products));
    }
}
