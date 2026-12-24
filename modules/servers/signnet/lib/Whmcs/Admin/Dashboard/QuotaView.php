<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\QuotaItem;
use SignNet\ResellerApi\Model\QuotaPlan;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Html;

/**
 * The reseller's Sign.net plan and what is left of each allowance item.
 */
final class QuotaView
{
    private const HEADINGS = [
        'Item',
        'Included',
        'Allocated now',
        'Used outside packages',
        'Remaining',
        'Used',
        'Past the allowance',
        '',
    ];

    /** %1$s is "cycle" or "plan"; %2$s is what giving less does to the bill. */
    private const NOTES = [
        'Remaining is what you can still promise to portals now. Your bill counts the most each portal was given '
            . 'since the %1$s began, or what it used if that is more, deleted portals included. So deleting a portal, '
            . 'or moving it to a smaller package, frees allowance at once but %2$s.',
        'Used outside packages is what your own team used, and what private labels used beyond their packages. '
            . 'Sign.net takes it from your allowance, as it does an allocation.',
        'Used counts documents and notarisations since the %1$s began. Templates are what is held now; seats may be '
            . 'the most held at once since then.',
    ];

    /**
     * @param int $lowPercent Below this share of an item's allowance left, the item is flagged.
     */
    public static function render(Quota $quota, int $lowPercent): string
    {
        if ($quota->plan === null) {
            return AdminHtml::alert(
                'warning',
                'Sign.net has not put your account on a plan yet — packages cannot be assigned.',
            );
        }
        $rows = array_map(
            static fn (string $itemCode): array => self::row($itemCode, $quota->item($itemCode), $lowPercent),
            ItemCode::ALL,
        );

        return '<p>' . Html::escape(self::planLine($quota->plan, $quota->windowFrom)) . '</p>'
            . Html::table(self::HEADINGS, $rows, 'table table-striped')
            . AdminHtml::helpList(self::notes($quota->plan));
    }

    /** Sign.net does not say when the cycle ends, only when it began. */
    private static function planLine(QuotaPlan $plan, ?int $windowFrom): string
    {
        $line = sprintf('Plan: %s (%s).', $plan->packageName, CatalogueLabels::cycle($plan->billingCycle));
        if ($windowFrom === null) {
            return $line;
        }

        return $line . sprintf(
            $plan->billingCycle === BillingCycle::ONE_TIME
                ? ' It began on %s (UTC) and does not renew.'
                : ' This cycle began on %s (UTC).',
            gmdate('Y-m-d', intdiv($windowFrom, 1000)),
        );
    }

    /**
     * @return list<string>
     */
    private static function notes(QuotaPlan $plan): array
    {
        [$period, $effectOnBill] = $plan->billingCycle === BillingCycle::ONE_TIME
            ? ['plan', 'does not lower your bill']
            : ['cycle', 'lowers your bill only from the next cycle'];

        return array_map(static fn (string $note): string => sprintf($note, $period, $effectOnBill), self::NOTES);
    }

    /**
     * @return list<string>
     */
    private static function row(string $itemCode, ?QuotaItem $item, int $lowPercent): array
    {
        $label = Html::escape(CatalogueLabels::item($itemCode));
        if ($item === null || self::isNotInThePlan($item)) {
            return [$label, '—', '—', '—', '—', '—', '—', 'Not in your plan'];
        }

        return [
            $label,
            Html::escape($item->includedQty),
            Html::escape($item->allocatedNow),
            Html::escape($item->usedOutsideAllocations()),
            Html::escape($item->remaining),
            Html::escape($item->used),
            Html::escape(self::pastTheAllowance($item->overageBundleSize)),
            self::flag($item, $lowPercent),
        ];
    }

    /** Sign.net lists every item, also one the plan neither includes nor sells past an allowance of none. */
    private static function isNotInThePlan(QuotaItem $item): bool
    {
        return max(
            $item->includedQty,
            $item->allocatedNow,
            $item->used,
            $item->usedOutsideAllocations(),
            $item->overageBundleSize ?? 0,
        ) === 0;
    }

    private static function pastTheAllowance(?int $bundleSize): string
    {
        return match ($bundleSize) {
            null => '—',
            0 => 'Not billed; Sign.net may refuse it',
            default => sprintf('Billed in bundles of %d', $bundleSize),
        };
    }

    private static function flag(QuotaItem $item, int $lowPercent): string
    {
        if ($item->overAllocatedBy > 0) {
            return self::label('danger', sprintf('Over-allocated by %d', $item->overAllocatedBy));
        }
        if ($item->includedQty === 0) {
            return '';
        }
        if ($item->remaining <= 0) {
            return self::label('warning', 'None left');
        }

        return $item->remaining * 100 < $item->includedQty * $lowPercent
            ? self::label('warning', sprintf('Low: less than %d%% left', $lowPercent))
            : '';
    }

    private static function label(string $level, string $text): string
    {
        return '<span class="label label-' . $level . '">' . Html::escape($text) . '</span>';
    }
}
