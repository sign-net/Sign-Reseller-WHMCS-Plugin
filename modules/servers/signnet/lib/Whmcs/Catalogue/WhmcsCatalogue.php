<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Catalogue;

use Illuminate\Database\Query\Builder;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * WHMCS's own products, product groups and server groups, each as id => name. WHMCS keeps the
 * names HTML-encoded, as administrators' input reaches it; they are answered as typed.
 */
final class WhmcsCatalogue
{
    /** The modules whose products can be made to sell a package: none, and this one. */
    public const LINKABLE_MODULES = ['', Version::MODULE];

    /**
     * @return array<int, string>
     */
    public static function linkableProducts(): array
    {
        return self::names(
            Capsule::table('tblproducts')->whereIn('servertype', self::LINKABLE_MODULES)->orWhereNull('servertype'),
        );
    }

    /**
     * The products this module provisions.
     *
     * @return array<int, string>
     */
    public static function signNetProducts(): array
    {
        return self::names(self::ofThisModule());
    }

    /**
     * Those of them that suit a price on $billingCycle. WHMCS charges an option whenever it bills the product, so a
     * one-time price suits one-time products, any other price recurring ones, and no price a free one.
     *
     * @return array<int, string>
     */
    public static function signNetProductsBilledLike(string $billingCycle): array
    {
        return self::names(self::ofThisModule()->where('paytype', PriceMapper::payType($billingCycle)));
    }

    /**
     * Those of them set to sell a package.
     *
     * @return array<int, string>
     */
    public static function signNetProductsSelling(string $packageId): array
    {
        return self::names(self::ofThisModule()->where('configoption1', $packageId));
    }

    /**
     * Those customers can still order it with: WHMCS stops selling a retired product.
     *
     * @return array<int, string>
     */
    public static function signNetProductsOnSale(string $packageId): array
    {
        return self::names(self::ofThisModule()->where('configoption1', $packageId)->where('retired', 0));
    }

    /**
     * @return array<int, string>
     */
    public static function productGroups(): array
    {
        return self::names(Capsule::table('tblproductgroups'));
    }

    /**
     * @return array<int, string>
     */
    public static function serverGroups(): array
    {
        return self::names(Capsule::table('tblservergroups'));
    }

    private static function ofThisModule(): Builder
    {
        return Capsule::table('tblproducts')->where('servertype', Version::MODULE);
    }

    /**
     * @return array<int, string>
     */
    private static function names(Builder $query): array
    {
        $names = [];
        foreach (Rows::all($query->select('id', 'name')->orderBy('name')->orderBy('id')) as $row) {
            $names[(int) $row['id']] = htmlspecialchars_decode((string) $row['name'], ENT_QUOTES);
        }

        return $names;
    }
}
