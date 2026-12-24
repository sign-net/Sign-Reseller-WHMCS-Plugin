<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Packages;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Admin\PlanCycle;
use SignNet\Whmcs\Support\Html;

/**
 * The forms that create and edit a package.
 */
final class PackageFormView
{
    private const CHANGE_REACHES = 'New quantities only reach portals given the package afterwards: a portal that '
        . 'already holds it keeps the ones it was given, from cycle to cycle.';

    /**
     * @param list<string> $currencies WHMCS's currency codes; the package's prices are in one of them.
     */
    public static function create(
        AdminRequest $request,
        PackageFormValues $values,
        array $currencies,
        PlanCycle $planCycle,
    ): string {
        $currencyOptions = array_combine($currencies, $currencies);
        $fields = AdminHtml::field(
            'Code',
            AdminHtml::input('code', $values->code, ['required' => true, 'maxlength' => '50']),
            'Stored in upper case. Codes are permanent: once used, a code can never be used again, even after '
                . 'the package is archived.',
        )
            . self::nameAndDescription($values)
            . AdminHtml::field('Currency', AdminHtml::select('currency', $currencyOptions, $values->currency))
            . AdminHtml::field(
                'Billing cycle',
                AdminHtml::select('billing_cycle', CatalogueLabels::CYCLES, $values->billingCycle),
                'WHMCS products made from the package are billed on it. The quantities below do not follow it.',
            )
            . self::priceAndItems($values, $planCycle, ['Quantities can be changed later. ' . self::CHANGE_REACHES]);

        return '<h2>New package</h2>' . AdminHtml::form(
            $request->url('packages', ['action' => 'create']),
            $fields . self::buttons($request, 'Create package'),
        );
    }

    /**
     * @param int|null $assignedCount How many live portals hold the package; null when Sign.net has not said.
     */
    public static function edit(
        AdminRequest $request,
        string $packageId,
        PackageFormValues $values,
        PlanCycle $planCycle,
        ?int $assignedCount,
    ): string {
        $fixed = sprintf(
            'Code %s, priced in %s, billed %s. These cannot change.',
            $values->code,
            $values->currency,
            strtolower(CatalogueLabels::cycle($values->billingCycle)),
        );
        $fields = '<p>' . Html::escape($fixed) . '</p>'
            . AdminHtml::hidden('code', $values->code)
            . AdminHtml::hidden('currency', $values->currency)
            . AdminHtml::hidden('billing_cycle', $values->billingCycle)
            . self::nameAndDescription($values)
            . self::priceAndItems($values, $planCycle)
            . AdminHtml::checkbox('is_active', $values->isActive, 'Active: portals can be given this package');

        return '<h2>' . Html::escape('Edit package ' . $values->code) . '</h2>'
            . $planCycle->mismatch('package', $values->billingCycle, $values->quantities())
            . AdminHtml::alert('info', self::holders($assignedCount) . self::CHANGE_REACHES)
            . AdminHtml::form(
                $request->url('packages', ['action' => 'edit', 'id' => $packageId]),
                $fields . self::buttons($request, 'Save changes'),
            );
    }

    private static function holders(?int $assignedCount): string
    {
        return match ($assignedCount) {
            null => '',
            0 => 'No portal holds this package now. ',
            default => sprintf('%d portal(s) hold this package now. ', $assignedCount),
        };
    }

    /** Sign.net's limits, which its refusal does not name; a browser counts them as Sign.net does. */
    private static function nameAndDescription(PackageFormValues $values): string
    {
        $name = AdminHtml::input('name', $values->name, ['required' => true, 'maxlength' => '255']);
        $description = AdminHtml::textarea('description', $values->description, ['maxlength' => '1024']);

        return AdminHtml::field('Name', $name) . AdminHtml::field('Description', $description);
    }

    /**
     * @param list<string> $notes More to say about the quantities.
     */
    private static function priceAndItems(PackageFormValues $values, PlanCycle $planCycle, array $notes = []): string
    {
        return AdminHtml::field(
            'Base price',
            AdminHtml::input('base_price', $values->basePrice, ['placeholder' => '19.00']),
            'Your price for the package. Sign.net only records it; WHMCS products made from the package start '
                . 'with it, and keep their own price when it changes here.',
        )
            . self::itemsTable($values)
            . AdminHtml::helpList([
                $planCycle->explanation('package'),
                'Leave Included blank to leave an item out. The portal\'s owner takes one seat, and without templates '
                    . 'nobody on the portal can make one.',
                'A portal may notarise every document unless its sender chooses not to, so expect about one '
                    . 'notarisation per document. A portal given no notarisations notarises from your own allowance.',
                'The overage bundles are a note for yourself: neither Sign.net nor WHMCS charges your customers for '
                    . 'them.',
                ...$notes,
            ]);
    }

    private static function itemsTable(PackageFormValues $values): string
    {
        $rows = [];
        foreach (ItemCode::ALL as $itemCode) {
            $fields = $values->items[$itemCode] ?? ['included' => '', 'bundleSize' => '', 'bundlePrice' => ''];
            $rows[] = [
                Html::escape(CatalogueLabels::item($itemCode)),
                AdminHtml::input('items[' . $itemCode . '][included]', $fields['included']),
                AdminHtml::input('items[' . $itemCode . '][bundle_size]', $fields['bundleSize']),
                AdminHtml::input('items[' . $itemCode . '][bundle_price]', $fields['bundlePrice']),
            ];
        }

        return Html::table(['Item', 'Included', 'Overage bundle size', 'Overage bundle price'], $rows);
    }

    private static function buttons(AdminRequest $request, string $submit): string
    {
        return AdminHtml::submit($submit) . ' '
            . AdminHtml::link($request->url('packages'), 'Cancel', 'btn btn-default');
    }
}
