<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Packages;

use SignNet\ResellerApi\Model\Package;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
use SignNet\Whmcs\Admin\SignNetServer;
use SignNet\Whmcs\Catalogue\Currencies;
use SignNet\Whmcs\Catalogue\ProductFactory;
use SignNet\Whmcs\Catalogue\ProductSpec;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Html;

/**
 * Selling a package in WHMCS: creating a product for it, or pointing an existing product at it.
 */
final class ProductActions
{
    public function __construct(private readonly SignNetServer $server)
    {
    }

    public function render(AdminRequest $request, string $packageId): string
    {
        try {
            $package = $this->server->pageClient()->getPackage($packageId);
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error))
                . AdminHtml::link($request->url('packages'), 'Back to packages', 'btn btn-default');
        }
        if (!$package->isActive) {
            return AdminHtml::alert('warning', sprintf(
                'Package %s is archived in Sign.net, so orders for a product selling it would fail. Activate it '
                . 'to sell it in WHMCS.',
                $package->code,
            )) . AdminHtml::link($request->url('packages'), 'Back to packages', 'btn btn-default');
        }
        $outcome = match (true) {
            !$request->isPost() => '',
            $request->action() === 'link' => $this->link($request, $package),
            default => $this->create($request, $package),
        };

        return $outcome . ProductForms::render($request, $package);
    }

    private function create(AdminRequest $request, Package $package): string
    {
        try {
            $productId = (new ProductFactory())->create($package, self::spec($request, $package));
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }

        return self::success(
            sprintf('WHMCS product #%d was created to sell package %s.', $productId, $package->code),
            $productId,
        ) . self::missingPrices($package);
    }

    private function link(AdminRequest $request, Package $package): string
    {
        $productId = (int) $request->post('product_id');
        try {
            (new ProductFactory())->link($productId, $package->packageId);
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }

        return self::success(
            sprintf('WHMCS product #%d now sells package %s through Sign.net.', $productId, $package->code),
            $productId,
        );
    }

    /**
     * @throws \InvalidArgumentException When no product group was chosen.
     */
    private static function spec(AdminRequest $request, Package $package): ProductSpec
    {
        $groupId = (int) $request->post('group_id');
        if ($groupId <= 0) {
            throw new \InvalidArgumentException('Choose the product group the new product goes in.');
        }
        $serverGroupId = (int) $request->post('server_group_id');
        return new ProductSpec(
            $groupId,
            $request->post('name') === '' ? $package->name : $request->post('name'),
            $serverGroupId > 0 ? $serverGroupId : null,
            ProductSettings::fromParams([
                'configoption1' => $package->packageId,
                'configoption2' => $request->post('over_allowance'),
                'configoption3' => $request->post('termination'),
                'configoption4' => $request->post('usage'),
                'configoption5' => $request->post('people'),
                'configoption6' => $request->post('branding'),
            ]),
            EmailTemplateInstaller::install(),
        );
    }

    /**
     * A new product is priced in the package's currency alone. No rate is guessed for the others.
     */
    private static function missingPrices(Package $package): string
    {
        $currencies = Currencies::codesExcept([Currencies::idForCode($package->currency)]);

        return $currencies === [] ? '' : AdminHtml::alert('warning', sprintf(
            'The product has no price in %s. Enter it on the Pricing tab: Sign.net prices the package in %s only.',
            implode(', ', $currencies),
            $package->currency,
        ));
    }

    private static function success(string $text, int $productId): string
    {
        return AdminHtml::alertHtml('success', Html::escape($text) . ' ' . AdminHtml::link(
            'configproducts.php?action=edit&id=' . $productId,
            'Open the product',
        ));
    }
}
