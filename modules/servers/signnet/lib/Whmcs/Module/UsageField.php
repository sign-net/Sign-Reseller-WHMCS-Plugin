<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Usage\UsageReading;

/**
 * What a portal used of its package, on the service's admin page.
 */
final class UsageField
{
    private const NOT_COUNTED = 'Extra use is not counted for charging, because the portal does not hold what its '
        . 'service sells: click Apply plan to give it that.';

    /**
     * @param UsageReading|null $reading Null when what the portal used has not been read yet.
     * @param bool $isUncounted Whether the product charges for extra use, and the plugin does not count it.
     */
    public static function html(?UsageReading $reading, bool $isUncounted): string
    {
        return ($reading === null ? 'Not read yet. WHMCS\'s cron reads it about once an hour.' : self::table($reading))
            . ($isUncounted ? ' ' . self::NOT_COUNTED : '');
    }

    private static function table(UsageReading $reading): string
    {
        $rows = array_map(static fn (string $itemCode): array => [
            Html::escape(CatalogueLabels::item($itemCode)),
            (string) $reading->used($itemCode),
            (string) ($reading->covered($itemCode) - $reading->carried($itemCode)),
            in_array($itemCode, UsageReading::USED_UP, true) ? (string) $reading->carried($itemCode) : '',
            self::left($reading, $itemCode),
        ], ItemCode::ALL);

        return Html::table(['Item', 'Used', 'In the package', 'Carried over', 'Left'], $rows)
            . Html::escape(self::counted($reading) . ' ' . self::read($reading));
    }

    private static function left(UsageReading $reading, string $itemCode): string
    {
        if (
            $reading->covered($itemCode) === 0
            && ($itemCode === ItemCode::NOTARIZATIONS || !$reading->hasPackage())
        ) {
            return 'From your allowance';
        }
        $past = $reading->pastPackage($itemCode);
        if ($past > 0) {
            return Html::label('danger', sprintf('%d past the package', $past));
        }
        $left = (string) $reading->left($itemCode);

        return $reading->isRunningLow($itemCode)
            ? $left . ' ' . Html::label('warning', 'Running low')
            : $left;
    }

    private static function counted(UsageReading $reading): string
    {
        return sprintf(
            'Documents and notarisations are counted from %s%s; seats and templates are those in use now.',
            self::day($reading->cycleStart),
            $reading->cycleEnd === null ? '' : ' and start again on ' . self::day($reading->cycleEnd),
        );
    }

    private static function read(UsageReading $reading): string
    {
        $text = sprintf('Read from Sign.net %s UTC.', gmdate('Y-m-d H:i', $reading->readAt));

        return $reading->isStale()
            ? $text . ' It is read about once an hour, so check that WHMCS\'s cron is running, and look in the module '
                . 'log.'
            : $text;
    }

    private static function day(int $milliseconds): string
    {
        return gmdate('Y-m-d', intdiv($milliseconds, 1_000));
    }
}
