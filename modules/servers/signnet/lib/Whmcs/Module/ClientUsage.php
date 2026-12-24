<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\CatalogueLabels;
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
            $used = $reading->used($itemCode);
            $covered = $reading->covered($itemCode);
            if ($used === 0 && $covered === 0) {
                continue;
            }
            $items[] = [
                'item' => CatalogueLabels::item($itemCode),
                'used' => $used,
                'covered' => $covered,
                'carried' => $reading->carried($itemCode),
                'past' => $covered === 0 ? 0 : $reading->pastPackage($itemCode),
                'isRunningLow' => $reading->isRunningLow($itemCode),
            ];
        }

        return [
            'items' => $items,
            'isRunningLow' => in_array(true, array_column($items, 'isRunningLow'), true),
            'hasCarried' => array_sum(array_column($items, 'carried')) > 0,
            'countedFrom' => self::day($reading->cycleStart),
            'startsAgain' => $reading->cycleEnd === null ? null : self::day($reading->cycleEnd),
        ];
    }

    /**
     * The day as WHMCS writes dates for customers.
     */
    private static function day(int $milliseconds): string
    {
        return fromMySQLDate(gmdate('Y-m-d', intdiv($milliseconds, 1_000)), false, true);
    }
}
