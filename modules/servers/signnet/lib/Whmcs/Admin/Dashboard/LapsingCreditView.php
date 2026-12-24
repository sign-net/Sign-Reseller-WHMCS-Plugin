<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\ResellerApi\Model\Points;
use SignNet\ResellerApi\Model\PointsPool;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Html;

/**
 * Documents and notarisations left from earlier cycles that lapse within days: the reseller's own, and its portals',
 * whose customers may want to know.
 */
final class LapsingCreditView
{
    /** As long before as Sign.net's own alerts say so. */
    private const NOTICE_SECONDS = 7 * 86_400;

    private const MOST_SHOWN = 20;

    /**
     * @param int $now Seconds since the Unix epoch.
     */
    public static function render(Points $points, int $now): string
    {
        $lapsing = self::lapsing('Your own pool', $points->reseller, $now);
        foreach ($points->privateLabels as $portal) {
            array_push($lapsing, ...self::lapsing($portal->primaryHost, $portal, $now));
        }
        if ($lapsing === []) {
            return '';
        }
        usort($lapsing, static fn (array $one, array $other): int => $other[2] <=> $one[2]);
        $rows = array_map(
            static fn (array $credit): array => array_map([Html::class, 'escape'], $credit),
            array_slice($lapsing, 0, self::MOST_SHOWN),
        );
        $more = count($lapsing) - self::MOST_SHOWN;

        return '<p>What a cycle leaves of documents and notarisations carries over, then lapses. This lapses within 7 '
            . 'days:</p>' . Html::table(['Held by', 'Item', 'Units', 'Lapses on (UTC)'], $rows, 'table table-striped')
            . ($more > 0 ? sprintf('<p>and %d more</p>', $more) : '');
    }

    /**
     * @return list<array{string, string, int, string}> Who holds it, the item, how many units, and the day they lapse.
     */
    private static function lapsing(string $holder, PointsPool $pool, int $now): array
    {
        $lapsing = [];
        foreach ($pool->buckets as $bucket) {
            $lapsesAt = $bucket->nextLapseAt === null ? null : intdiv($bucket->nextLapseAt, 1_000);
            if ($lapsesAt === null || $lapsesAt > $now + self::NOTICE_SECONDS) {
                continue;
            }
            $lapsing[] = [
                $holder,
                CatalogueLabels::item($bucket->itemCode),
                (int) $bucket->nextLapseUnits,
                gmdate('Y-m-d', $lapsesAt),
            ];
        }

        return $lapsing;
    }
}
