<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Packages;

use SignNet\ResellerApi\Model\Package;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Catalogue\PriceMapper;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Support\Html;

/**
 * The forms that create a WHMCS product for a package, or link an existing product to it. A failed
 * submission comes back with what was chosen.
 */
final class ProductForms
{
    private const OVER_ALLOWANCE = [
        ProductSettings::OVER_ALLOWANCE_HOLD => 'Hold them for approval',
        ProductSettings::OVER_ALLOWANCE_AUTO => 'Confirm them automatically',
    ];

    private const TERMINATION = [
        ProductSettings::TERMINATE_ON_CANCELLATION_REQUEST => 'Only after the client asks to cancel',
        ProductSettings::TERMINATE_ALWAYS => 'Always',
        ProductSettings::TERMINATE_NEVER => 'Never, unless an administrator allows it',
    ];

    private const ABOUT_UPGRADES = 'On the product\'s Upgrades tab, offer only products with larger packages. WHMCS '
        . 'credits a customer who moves to a smaller one, but Sign.net bills you for the most their portal held in '
        . 'your plan\'s cycle.';

    public static function render(AdminRequest $request, Package $package): string
    {
        $price = sprintf(
            '%s %s, %s',
            PriceMapper::toDecimal($package->basePriceMinor),
            $package->currency,
            strtolower(CatalogueLabels::cycle($package->billingCycle)),
        );

        return '<h2>' . Html::escape(sprintf('Sell %s (%s) in WHMCS', $package->name, $package->code)) . '</h2>'
            . '<p>' . Html::escape(self::ABOUT_UPGRADES) . '</p>'
            . self::createForm($request, $package, $price)
            . self::linkForm($request, $package)
            . '<p>' . AdminHtml::link($request->url('packages'), 'Back to packages', 'btn btn-default') . '</p>';
    }

    private static function createForm(AdminRequest $request, Package $package, string $price): string
    {
        $groups = WhmcsCatalogue::productGroups();
        if ($groups === []) {
            return '<h3>Create a product</h3>'
                . AdminHtml::alert('info', 'Create a product group first (System Settings > Products/Services).');
        }
        $fields = AdminHtml::field('Product group', AdminHtml::select('group_id', $groups, $request->post('group_id')))
            . AdminHtml::field(
                'Product name',
                AdminHtml::input('name', $request->posted('name') ? $request->post('name') : $package->name),
            )
            . AdminHtml::field(
                'Server group',
                AdminHtml::select(
                    'server_group_id',
                    ['' => 'None'] + WhmcsCatalogue::serverGroups(),
                    $request->post('server_group_id'),
                ),
                'Optional: the group of Sign.net servers WHMCS picks from.',
            )
            . self::policyFields($request)
            . self::customerFields($request);
        $intro = sprintf(
            'The product uses the Sign.net module, is priced at %s, is set up as soon as it is paid for, asks '
            . 'for the portal\'s address and name when ordered, and sends the "Sign.net Portal Welcome" email.',
            $price,
        );

        return '<h3>Create a product</h3><p>' . Html::escape($intro) . '</p>' . AdminHtml::form(
            $request->url('packages', ['action' => 'product', 'id' => $package->packageId]),
            $fields . AdminHtml::submit('Create product'),
        );
    }

    private static function policyFields(AdminRequest $request): string
    {
        return AdminHtml::field(
            'Orders that would go over your Sign.net allowance',
            AdminHtml::select('over_allowance', self::OVER_ALLOWANCE, $request->post('over_allowance')),
        )
            . AdminHtml::field(
                'Automated termination',
                AdminHtml::select('termination', self::TERMINATION, $request->post('termination')),
                'When Terminate may delete a portal, whoever runs it. Deleting cannot be undone, and an address whose '
                    . 'domain was connected can never be used again. "Allow deletion" on the service page lets one '
                    . 'Terminate through that this setting refuses.',
            );
    }

    /**
     * What the product's customers see and do in the client area. None of it is on until the reseller chooses it.
     */
    private static function customerFields(AdminRequest $request): string
    {
        return AdminHtml::field(
            'Usage',
            AdminHtml::select('usage', ProductSettings::USAGE_CHOICES, $request->post('usage')),
            'To charge for use past the package, turn on and price the metrics on the product\'s Module Settings tab '
                . 'too.',
        )
            . AdminHtml::field(
                'People on the portal',
                AdminHtml::select('people', ProductSettings::PEOPLE_CHOICES, $request->post('people')),
                'You are billed for every person past your allowance, so charge for extra seats before you let '
                    . 'customers add any number.',
            )
            . AdminHtml::field(
                'Colours and logos',
                AdminHtml::select('branding', ProductSettings::BRANDING_CHOICES, $request->post('branding')),
            );
    }

    private static function linkForm(AdminRequest $request, Package $package): string
    {
        $products = [];
        foreach (WhmcsCatalogue::linkableProducts() as $productId => $name) {
            $products[$productId] = CatalogueLabels::product($productId, $name);
        }
        if ($products === []) {
            return '';
        }
        $field = AdminHtml::field(
            'Product',
            AdminHtml::select('product_id', $products, $request->post('product_id')),
            'Your products with no module, and those already on the Sign.net module. The one you choose sells this '
                . 'package from then on, and gains the portal address and name order fields if it lacks them. Its '
                . 'prices are left as they are.',
        );

        return '<h3>Or link an existing product</h3>' . AdminHtml::form(
            $request->url('packages', ['action' => 'link', 'id' => $package->packageId]),
            $field . AdminHtml::submit('Link product', 'btn btn-default'),
        );
    }
}
