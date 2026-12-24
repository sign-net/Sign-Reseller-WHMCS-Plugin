<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Addons;

use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Catalogue\AddonOption;
use SignNet\Whmcs\Catalogue\PriceMapper;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Provisioning\OrderDetails;
use SignNet\Whmcs\Support\Html;

/**
 * The form that creates an add-on's configurable option, or changes which products offer it.
 */
final class ConfigOptionForm
{
    private const DEFAULT_MAX_QUANTITY = '100';

    private const RECURRING_ONLY = 'Recurring products using the Sign.net module. On a one-time product, WHMCS would '
        . 'charge this add-on for one month only, and on a free one not at all.';
    private const ONE_TIME_ONLY = 'One-time products using the Sign.net module. On a recurring product, WHMCS would '
        . 'charge this add-on\'s price every month, or not at all. To sell it there, create an add-on with a recurring '
        . 'billing cycle instead.';

    public static function render(AdminRequest $request, Addon $addon, ?AddonOption $option): string
    {
        $maxQuantity = $request->posted('max_quantity')
            ? $request->post('max_quantity')
            : (string) ($option->maxQuantity ?? self::DEFAULT_MAX_QUANTITY);
        $fields = AdminHtml::field(
            'Maximum quantity',
            AdminHtml::input('max_quantity', $maxQuantity, [
                'type' => 'number',
                'min' => (string) ConfigOptionActions::LEAST_MAX_QUANTITY,
            ]),
            'The most units one order can take: 1 or more, because WHMCS reads a maximum of 0 as no limit. '
            . 'Customers can always choose 0. To stop selling the add-on, untick every product under "Offer it on" '
            . 'or, if customers already have it, hide the option in its option group.',
        ) . self::productChoices($request, $addon, $option);

        return '<h2>' . Html::escape(sprintf('Sell %s (%s) in WHMCS', $addon->name, $addon->code)) . '</h2>'
            . ($addon->isActive ? '' : AdminHtml::alert('warning', 'This add-on is archived in Sign.net, so orders '
                . 'for it fail. Activate it, untick every product or, if customers already have it, hide the option in '
                . 'its option group.'))
            . self::missingPrices($addon, $option)
            . '<p>' . Html::escape(self::intro($addon, $option)) . '</p>'
            . AdminHtml::form(
                $request->url('addons', ['action' => 'option', 'id' => $addon->addonId]),
                $fields . AdminHtml::submit($option === null ? 'Create configurable option' : 'Save'),
            )
            . '<p>' . AdminHtml::link($request->url('addons'), 'Back to add-ons', 'btn btn-default') . '</p>';
    }

    /**
     * A link to the option group in WHMCS, where its prices are set.
     */
    public static function groupLink(AddonOption $option): string
    {
        return AdminHtml::link(
            'configproductoptions.php?action=managegroup&id=' . $option->groupId,
            'Open the option group',
        );
    }

    private static function missingPrices(Addon $addon, ?AddonOption $option): string
    {
        if ($addon->priceMinor === 0 || $option === null || $option->unpricedCurrencies === []) {
            return '';
        }
        $text = sprintf(
            'The option has no price in %s. Enter it in the option group: Sign.net prices the add-on in %s only. ',
            implode(', ', $option->unpricedCurrencies),
            $addon->currency,
        );

        return AdminHtml::alertHtml('warning', Html::escape($text) . self::groupLink($option));
    }

    private static function intro(Addon $addon, ?AddonOption $option): string
    {
        if ($option !== null) {
            return sprintf(
                'This add-on is sold through option group "%s". Saving changes its maximum quantity and which '
                . 'products offer it; its prices in WHMCS are left as they are.',
                $option->groupName,
            );
        }

        return sprintf(
            'Creates the option group "Sign.net add-on: %s" with a Quantity option named "%s", priced at %s %s '
            . 'per unit, %s%s.',
            $addon->name,
            OrderDetails::ADDON_OPTION_PREFIX . strtoupper($addon->code) . '|' . $addon->name,
            PriceMapper::toDecimal($addon->priceMinor),
            $addon->currency,
            strtolower(CatalogueLabels::cycle($addon->billingCycle)),
            self::isOneTime($addon) ? '' : ', and the same per month on products billed on other cycles',
        );
    }

    private static function productChoices(AdminRequest $request, Addon $addon, ?AddonOption $option): string
    {
        $linked = $option->linkedProductIds ?? [];
        $chosen = $request->isPost() ? $request->postIds('products') : $linked;
        $suited = WhmcsCatalogue::signNetProductsBilledLike($addon->billingCycle);
        $unsuited = array_diff_key(
            array_intersect_key(WhmcsCatalogue::signNetProducts(), array_flip($linked)),
            $suited,
        );
        $boxes = '';
        foreach ($suited + $unsuited as $productId => $name) {
            $boxes .= AdminHtml::checkbox(
                'products[]',
                in_array($productId, $chosen, true),
                CatalogueLabels::product($productId, $name)
                    . (isset($unsuited[$productId]) ? ': WHMCS charges it wrongly here, so untick it' : ''),
                (string) $productId,
            );
        }

        return AdminHtml::field(
            'Offer it on',
            $boxes === '' ? self::nothingToOfferItOn($addon) : $boxes,
            self::isOneTime($addon) ? self::ONE_TIME_ONLY : self::RECURRING_ONLY,
        );
    }

    private static function nothingToOfferItOn(Addon $addon): string
    {
        return AdminHtml::alert('info', sprintf(
            'No %s WHMCS product uses the Sign.net module yet. Create one from a package first; the option can be '
                . 'linked to it afterwards.',
            self::isOneTime($addon) ? 'one-time' : 'recurring',
        ));
    }

    private static function isOneTime(Addon $addon): bool
    {
        return $addon->billingCycle === BillingCycle::ONE_TIME;
    }
}
