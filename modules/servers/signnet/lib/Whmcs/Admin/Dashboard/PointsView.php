<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\ResellerApi\Model\PointsBucket;
use SignNet\ResellerApi\Model\PointsPool;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Html;

/**
 * The reseller's own points pool, as Sign.net's console shows it.
 */
final class PointsView
{
    private const HELP = 'Your pool pays for what your own team uses, for portals without a package, and for the '
        . 'notarisations of portals whose package gives none. Assigning a package moves its units to the portal. What '
        . 'a portal uses past its package comes off your allowance, not off this pool, so Units left and Remaining '
        . 'can differ.';

    public static function render(PointsPool $pool): string
    {
        if (!$pool->hasPool) {
            return AdminHtml::alert('info', 'Your points pool opens when Sign.net puts you on a plan.');
        }

        return Html::table(
            ['Item', 'Units left', 'Points left', 'Points for one', 'Carried from earlier cycles', ''],
            array_map([self::class, 'row'], $pool->buckets),
            'table table-striped',
        ) . '<p class="help-block">' . Html::escape(self::HELP) . '</p>';
    }

    /**
     * @return list<string>
     */
    private static function row(PointsBucket $bucket): array
    {
        return [
            Html::escape(CatalogueLabels::item($bucket->itemCode)),
            Html::escape($bucket->units),
            Html::escape($bucket->points),
            Html::escape($bucket->pointsPerUnit),
            $bucket->carried === null ? '—' : Html::escape(self::carried($bucket)),
            self::flag($bucket),
        ];
    }

    private static function carried(PointsBucket $bucket): string
    {
        if ($bucket->nextLapseUnits === null || $bucket->nextLapseAt === null) {
            return (string) $bucket->carried;
        }

        return sprintf(
            '%d, of which %d %s on %s',
            $bucket->carried,
            $bucket->nextLapseUnits,
            $bucket->nextLapseUnits === 1 ? 'lapses' : 'lapse',
            gmdate('Y-m-d', intdiv($bucket->nextLapseAt, 1_000)),
        );
    }

    /**
     * The levels Sign.net's console uses: low is under a fifth of what the cycle put in.
     */
    private static function flag(PointsBucket $bucket): string
    {
        $credited = $bucket->creditedThisCycle();

        return match (true) {
            $bucket->units < 0 => Html::label('danger', sprintf('Overdrawn by %d', -$bucket->units)),
            $bucket->units === 0 => Html::label('danger', 'Nothing left'),
            $bucket->units * 5 < $credited => Html::label('warning', 'Running low'),
            default => '',
        };
    }
}
