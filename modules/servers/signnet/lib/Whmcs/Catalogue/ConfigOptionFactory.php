<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Catalogue;

use SignNet\ResellerApi\Model\Addon;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Provisioning\OrderDetails;
use SignNet\Whmcs\Support\Html;
use WHMCS\Database\Capsule;

/**
 * The configurable option through which WHMCS products sell a Sign.net add-on: a group of its own
 * holding one Quantity option named "addon_<CODE>|<Name>", from which the module reads how many
 * units a customer ordered.
 *
 * WHMCS keeps the text of configurable options HTML-encoded, and its order form prints it as stored,
 * so the names and descriptions written here are encoded too. The "addon_<CODE>" part is how the
 * module finds the add-on, so it stays as it is, and only codes it can carry unchanged are accepted.
 */
final class ConfigOptionFactory
{
    /** WHMCS's option type for a quantity the customer enters. */
    private const QUANTITY_TYPE = 4;

    /** What tblpricing calls the prices of configurable options. */
    private const PRICING_TYPE = 'configoptions';

    /** The add-on codes an option name carries unchanged, and the module reads back. */
    private const CODE_PATTERN = '/^[A-Z0-9_-]+$/D';

    public function find(string $addonCode): ?AddonOption
    {
        $row = self::rowsByCode()[strtoupper($addonCode)] ?? null;

        return $row === null ? null : self::fromRow($row);
    }

    /**
     * @return array<array-key, AddonOption> By add-on code, in upper case. PHP turns a numeric code into an int key.
     */
    public function all(): array
    {
        return array_map([self::class, 'fromRow'], self::rowsByCode());
    }

    /**
     * Whether WHMCS charges for the option on services billed in the currency and cycle.
     *
     * @param string $cycle As tblpricing names it: monthly, for instance.
     */
    public static function isBilled(AddonOption $option, int $currencyId, string $cycle): bool
    {
        $price = Capsule::table('tblpricing')
            ->where('type', self::PRICING_TYPE)
            ->where('relid', $option->unitId)
            ->where('currency', $currencyId)
            ->value($cycle);

        return (float) $price > 0;
    }

    /**
     * Creates the add-on's option priced per unit from the add-on or, when it already exists,
     * changes only its maximum, leaving its WHMCS prices as they are. Either way the option is
     * then linked to exactly the Sign.net products in $productIds; links to other products stay.
     *
     * @param list<int> $productIds Those WHMCS bills another way than the add-on are linked only if they already were.
     *
     * @return AddonOption The option as it now stands.
     *
     * @throws CatalogueException When WHMCS lacks the add-on's currency, or a new option could not
     *     carry the add-on's code.
     */
    public function save(Addon $addon, int $maxQuantity, array $productIds): AddonOption
    {
        Capsule::connection()->transaction(function () use ($addon, $maxQuantity, $productIds): void {
            $existing = $this->find($addon->code);
            if ($existing === null) {
                $groupId = self::create($addon, $maxQuantity);
            } else {
                $groupId = $existing->groupId;
                Capsule::table('tblproductconfigoptions')
                    ->where('id', $existing->optionId)
                    ->update(['qtymaximum' => $maxQuantity]);
            }
            self::linkSignNetProducts($groupId, $productIds, $addon->billingCycle);
        });

        return $this->find($addon->code) ?? throw new \LogicException('The add-on option was not saved.');
    }

    /**
     * @return int The new option group's id.
     */
    private static function create(Addon $addon, int $maxQuantity): int
    {
        $code = strtoupper($addon->code);
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new CatalogueException(sprintf(
                'Add-on %s cannot be sold as a configurable option: the module only reads codes made of the '
                . 'letters A to Z, digits, hyphens and underscores. Create an add-on with such a code to sell it '
                . 'in WHMCS.',
                $code,
            ));
        }
        $currencyId = Currencies::idForCode($addon->currency);
        $groupId = Capsule::table('tblproductconfiggroups')->insertGetId([
            'name' => Html::escape('Sign.net add-on: ' . $addon->name),
            'description' => Html::escape(sprintf('Sells Sign.net add-on %s by the unit.', $code)),
        ]);
        $optionId = Capsule::table('tblproductconfigoptions')->insertGetId([
            'gid' => $groupId,
            'optionname' => OrderDetails::ADDON_OPTION_PREFIX . $code . '|' . Html::escape($addon->name),
            'optiontype' => self::QUANTITY_TYPE,
            'qtyminimum' => 0,
            'qtymaximum' => $maxQuantity,
            'order' => 0,
            'hidden' => 0,
        ]);
        $subOptionId = Capsule::table('tblproductconfigoptionssub')->insertGetId([
            'configid' => $optionId,
            'optionname' => Html::escape($addon->name),
            'sortorder' => 0,
            'hidden' => 0,
        ]);
        Capsule::table('tblpricing')->insert(
            ['type' => self::PRICING_TYPE, 'currency' => $currencyId, 'relid' => $subOptionId]
            + PriceMapper::configOptionPricing($addon->billingCycle, $addon->priceMinor),
        );

        return $groupId;
    }

    /**
     * @param list<int> $productIds
     */
    private static function linkSignNetProducts(int $groupId, array $productIds, string $billingCycle): void
    {
        $linked = self::linkedProductIds($groupId);
        $signNetProducts = array_keys(WhmcsCatalogue::signNetProducts());
        $suited = array_keys(WhmcsCatalogue::signNetProductsBilledLike($billingCycle));
        $wanted = array_intersect($signNetProducts, $productIds, [...$suited, ...$linked]);
        Capsule::table('tblproductconfiglinks')
            ->where('gid', $groupId)
            ->whereIn('pid', array_values(array_diff($signNetProducts, $wanted)))
            ->delete();
        foreach (array_diff($wanted, $linked) as $productId) {
            Capsule::table('tblproductconfiglinks')->insert(['gid' => $groupId, 'pid' => $productId]);
        }
    }

    /**
     * @return list<int>
     */
    private static function linkedProductIds(int $groupId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['pid'],
            Rows::all(Capsule::table('tblproductconfiglinks')->select('pid')->where('gid', $groupId)->orderBy('pid')),
        );
    }

    /**
     * A price of 0.00 counts as none: WHMCS may store it for a currency nobody entered a price in.
     *
     * @return list<string>
     */
    private static function unpricedCurrencies(int $optionId): array
    {
        $prices = Capsule::table('tblpricing as pricing')
            ->join('tblproductconfigoptionssub as suboption', 'suboption.id', '=', 'pricing.relid')
            ->select('pricing.*')
            ->where('pricing.type', self::PRICING_TYPE)
            ->where('suboption.configid', $optionId);
        $priced = array_filter(Rows::all($prices), [PriceMapper::class, 'hasPrice']);

        return Currencies::codesExcept(
            array_values(array_map(static fn (array $row): int => (int) $row['currency'], $priced)),
        );
    }

    /**
     * @return array<array-key, array<string, mixed>> The first option of each add-on code, in upper case.
     */
    private static function rowsByCode(): array
    {
        $rows = Capsule::table('tblproductconfigoptions as configoption')
            ->join('tblproductconfiggroups as configgroup', 'configgroup.id', '=', 'configoption.gid')
            ->select('configoption.id', 'configoption.gid', 'configoption.optionname', 'configoption.qtymaximum')
            ->addSelect('configoption.hidden', 'configgroup.name')
            ->where('configoption.optionname', 'like', OrderDetails::ADDON_OPTION_PREFIX . '%')
            ->orderBy('configoption.id');
        $byCode = [];
        foreach (Rows::all($rows) as $row) {
            $code = self::addonCodeOf((string) $row['optionname']);
            if ($code !== null) {
                $byCode[$code] ??= $row;
            }
        }

        return $byCode;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fromRow(array $row): AddonOption
    {
        return new AddonOption(
            (int) $row['id'],
            (int) Capsule::table('tblproductconfigoptionssub')->where('configid', $row['id'])->min('id'),
            (int) $row['gid'],
            htmlspecialchars_decode((string) $row['name'], ENT_QUOTES),
            (int) $row['qtymaximum'],
            self::linkedProductIds((int) $row['gid']),
            (bool) $row['hidden'],
            self::unpricedCurrencies((int) $row['id']),
        );
    }

    /**
     * The add-on code an option name carries, read the way the module reads it; null for other options.
     */
    private static function addonCodeOf(string $optionName): ?string
    {
        $key = explode('|', $optionName, 2)[0];
        if (stripos($key, OrderDetails::ADDON_OPTION_PREFIX) !== 0) {
            return null;
        }

        return strtoupper(trim(substr($key, strlen(OrderDetails::ADDON_OPTION_PREFIX))));
    }
}
