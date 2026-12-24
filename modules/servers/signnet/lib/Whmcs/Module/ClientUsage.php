<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Texts;
use SignNet\Whmcs\Usage\UsageReading;

/**
 * What customers see of their portal's use on the service's Overview, for a product set to show it.
 */
final class ClientUsage
{
    /**
     * An item the package does not give, and the portal has not used, is left out.
     *
     * @return array<string, mixed> The template's variables.
     */
    public static function variables(UsageReading $reading): array
    {
        $items = [];
        foreach (ItemCode::ALL as $itemCode) {
            if ($reading->used($itemCode) > 0 || $reading->covered($itemCode) > 0) {
                $items[] = self::item($reading, $itemCode);
            }
        }

        return [
            'items' => $items,
            'isRunningLow' => in_array(true, array_column($items, 'isRunningLow'), true),
            'hasCarried' => array_sum(array_column($items, 'carried')) > 0,
            'counted' => self::counted($reading),
        ];
    }

    /**
     * @return array<string, string|int|bool>
     */
    private static function item(UsageReading $reading, string $itemCode): array
    {
        $texts = Texts::forCustomer();
        $values = [
            'item' => CatalogueLabels::item($itemCode, $texts),
            'used' => $reading->used($itemCode),
            'covered' => $reading->covered($itemCode),
            'carried' => $reading->carried($itemCode),
        ];
        $past = $values['covered'] === 0 ? 0 : $reading->pastPackage($itemCode);
        $text = match (true) {
            $values['covered'] === 0 => 'signnet_usage_none_included',
            $values['carried'] > 0 => 'signnet_usage_used_carried',
            default => 'signnet_usage_used',
        };

        return $values + [
            'text' => $texts->get($text, $values),
            'past' => $past === 0 ? '' : $texts->get('signnet_usage_over', ['count' => $past]),
            'isRunningLow' => $reading->isRunningLow($itemCode),
        ];
    }

    /**
     * Since when documents and notarisations are counted, and when that starts again.
     */
    private static function counted(UsageReading $reading): string
    {
        $texts = Texts::forCustomer();
        $start = self::day($reading->cycleStart);

        return $reading->cycleEnd === null
            ? $texts->get('signnet_usage_counted', ['start' => $start])
            : $texts->get('signnet_usage_counted_until', [
                'start' => $start,
                'renewal' => self::day($reading->cycleEnd),
            ]);
    }

    /**
     * The day as WHMCS writes dates for customers.
     */
    private static function day(int $milliseconds): string
    {
        return fromMySQLDate(gmdate('Y-m-d', intdiv($milliseconds, 1_000)), false, true);
    }
}
