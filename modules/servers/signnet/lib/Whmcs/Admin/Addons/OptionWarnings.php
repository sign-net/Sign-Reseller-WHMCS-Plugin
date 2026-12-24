<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Addons;

use SignNet\ResellerApi\Model\AddonSummary;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Catalogue\AddonOption;
use SignNet\Whmcs\Catalogue\ConfigOptionFactory;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Support\Html;

/**
 * The add-ons WHMCS sells in a way that fails or charges wrongly, such as an archived one it still offers.
 */
final class OptionWarnings
{
    private const ARCHIVED = 'Add-on %s is archived in Sign.net, but WHMCS still offers it on %s, and orders for it '
        . 'fail. Activate it, untick every product or, if customers already have it, hide the option in its option '
        . 'group.';
    private const CHARGED_WRONGLY = 'WHMCS charges add-on %s wrongly on %s: an add-on and its product must both be '
        . 'recurring, or both one-time. Untick it there.';
    private const UNPRICED = 'WHMCS has no price for add-on %s in %s. Enter it in the option group.';
    private const UNLIMITED = 'One order can take any number of add-on %s: its maximum is 0, which WHMCS reads as no '
        . 'limit. Enter a maximum and save.';

    /**
     * @param list<AddonSummary> $addons
     */
    public static function render(AdminRequest $request, array $addons): string
    {
        $options = (new ConfigOptionFactory())->all();
        $products = WhmcsCatalogue::signNetProducts();
        $html = '';
        foreach ($addons as $addon) {
            $option = $options[strtoupper($addon->code)] ?? null;
            if ($option === null || $option->isHidden) {
                continue;
            }
            $offeredOn = array_intersect_key($products, array_flip($option->linkedProductIds));
            foreach (self::problems($addon, $offeredOn, $option) as $problem) {
                $html .= AdminHtml::alertHtml('warning', Html::escape($problem) . ' ' . AdminHtml::link(
                    $request->url('addons', ['action' => 'option', 'id' => $addon->addonId]),
                    'Open its configurable option',
                ));
            }
        }

        return $html;
    }

    /**
     * @param array<int, string> $offeredOn Product id => name.
     *
     * @return list<string>
     */
    private static function problems(AddonSummary $addon, array $offeredOn, AddonOption $option): array
    {
        if ($offeredOn === []) {
            return [];
        }
        if (!$addon->isActive) {
            return [sprintf(self::ARCHIVED, $addon->code, CatalogueLabels::products($offeredOn))];
        }
        $problems = [];
        $unsuited = array_diff_key($offeredOn, WhmcsCatalogue::signNetProductsBilledLike($addon->billingCycle));
        if ($unsuited !== []) {
            $problems[] = sprintf(self::CHARGED_WRONGLY, $addon->code, CatalogueLabels::products($unsuited));
        }
        if ($addon->priceMinor > 0 && $option->unpricedCurrencies !== []) {
            $problems[] = sprintf(self::UNPRICED, $addon->code, implode(', ', $option->unpricedCurrencies));
        }
        if ($option->maxQuantity === 0) {
            $problems[] = sprintf(self::UNLIMITED, $addon->code);
        }

        return $problems;
    }
}
