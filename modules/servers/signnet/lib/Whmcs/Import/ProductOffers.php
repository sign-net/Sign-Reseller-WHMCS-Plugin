<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\Whmcs\Catalogue\PriceMapper;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * The products a portal can be billed on. One that is hidden or retired counts too: the terms a client has had for
 * long may no longer be on sale. One that is paid once does not, because an import asks for no invoice.
 */
final class ProductOffers
{
    private const RECURRING = 'recurring';
    private const FREE = 'free';

    /**
     * @param string|null $packageId The package the portal holds, null for none.
     *
     * @return array<string, ProductOffer> By key: every billing cycle each product has a price for in the client's
     *     currency, the products that sell the portal's package first.
     */
    public static function forClient(WhmcsClient $client, ?string $packageId): array
    {
        $own = [];
        $others = [];
        $prices = self::prices($client);
        foreach (self::products() as $product) {
            $sellsAnother = $packageId !== null && trim((string) $product['configoption1']) !== $packageId;
            $sold = $product['paytype'] === self::FREE ? [ProductOffer::FREE => ''] : $prices[$product['id']] ?? [];
            foreach ($sold as $cycle => $price) {
                $offer = new ProductOffer(
                    (int) $product['id'],
                    htmlspecialchars_decode((string) $product['name'], ENT_QUOTES),
                    $cycle,
                    $price,
                    $sellsAnother,
                );
                if ($sellsAnother) {
                    $others[$offer->key()] = $offer;
                } else {
                    $own[$offer->key()] = $offer;
                }
            }
        }

        return $own + $others;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function products(): array
    {
        return Rows::all(
            Capsule::table('tblproducts')
                ->where('servertype', Version::MODULE)
                ->where('configoption1', '!=', '')
                ->whereIn('paytype', [self::RECURRING, self::FREE])
                ->select('id', 'name', 'paytype', 'configoption1')
                ->orderBy('name')
                ->orderBy('id'),
        );
    }

    /**
     * @return array<int, array<string, string>> Product id => billing cycle => price with its currency.
     */
    private static function prices(WhmcsClient $client): array
    {
        $prices = [];
        $rows = Capsule::table('tblpricing')->where('type', 'product')->where('currency', $client->currencyId);
        foreach (Rows::all($rows) as $row) {
            $prices[(int) $row['relid']] = array_map(
                static fn (string $amount): string => $amount . ' ' . $client->currencyCode,
                PriceMapper::offered($row),
            );
        }

        return $prices;
    }
}
