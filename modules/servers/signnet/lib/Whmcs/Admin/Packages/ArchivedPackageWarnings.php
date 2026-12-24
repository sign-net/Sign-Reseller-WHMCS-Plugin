<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Packages;

use SignNet\ResellerApi\Model\PackageSummary;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Support\Html;

/**
 * The WHMCS products that still take orders for an archived package, which Sign.net gives nobody.
 */
final class ArchivedPackageWarnings
{
    /**
     * @param list<PackageSummary> $packages
     */
    public static function render(array $packages): string
    {
        $html = '';
        foreach ($packages as $package) {
            $products = $package->isActive ? [] : WhmcsCatalogue::signNetProductsOnSale($package->packageId);
            foreach ($products as $productId => $name) {
                $html .= self::warning($package->code, $productId, $name);
            }
        }

        return $html;
    }

    private static function warning(string $packageCode, int $productId, string $name): string
    {
        $text = sprintf(
            '%s sells package %s, which is archived in Sign.net, so orders for it fail. Retire the product on its '
                . 'Details tab, choose another package on its Module Settings tab, or activate the package.',
            CatalogueLabels::product($productId, $name),
            $packageCode,
        );

        return AdminHtml::alertHtml('warning', Html::escape($text) . ' ' . AdminHtml::link(
            'configproducts.php?action=edit&id=' . $productId,
            'Open the product',
        ));
    }
}
