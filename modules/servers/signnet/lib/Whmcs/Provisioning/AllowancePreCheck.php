<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\Package;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\Warning;

/**
 * Whether an order or a change of package fits what is left of the reseller's allowance, checked
 * before anything is made or ended, so one that would go past it waits for approval with nothing
 * half-done. Sign.net still has the last word: it asks for confirmation itself when an allocation
 * does not fit. Like Sign.net, this checks only the items the reseller's plan lists.
 */
final class AllowancePreCheck
{
    /**
     * @throws PlanException When Sign.net has put the reseller on no plan, so nothing can be assigned.
     */
    public static function requirePlan(Quota $quota): void
    {
        if (!$quota->hasPlan()) {
            throw new PlanException(
                'Sign.net has not put your reseller account on a plan yet, so no package can be assigned. '
                . 'Contact Sign.net.',
            );
        }
    }

    /**
     * What an order for a new portal would take past what is left.
     *
     * @param list<array{Addon, int}> $addons Each add-on ordered, with its quantity.
     *
     * @return list<Warning> One per item that does not fit.
     */
    public static function orderShortfalls(Quota $quota, Package $package, array $addons): array
    {
        $requested = [];
        foreach (self::allocations($package, $addons) as $quantities) {
            foreach ($quantities as $itemCode => $quantity) {
                $requested[$itemCode] = ($requested[$itemCode] ?? 0) + $quantity;
            }
        }
        $shortfalls = [];
        foreach ($requested as $itemCode => $quantity) {
            $item = $quota->item($itemCode);
            if ($item !== null && $quantity > $item->remaining) {
                $shortfalls[] = self::shortfall($itemCode, $quantity, $item->remaining);
            }
        }

        return $shortfalls;
    }

    /**
     * What a change of a portal's package would take past what is left once the portal gives up what it holds.
     * What it has used this cycle still counts against the allowance then, until a new allocation covers it. As
     * Sign.net does, this checks the package and each add-on in turn, and stops at the first that does not fit.
     *
     * @param array<string, int> $held What the portal's package and add-ons give it now, by item code.
     * @param array<string, int> $used What the portal has used in the reseller's cycle, by item code.
     * @param list<array{Addon, int}> $addons Each add-on it will hold, with its quantity.
     *
     * @return list<Warning> One per item that does not fit.
     */
    public static function swapShortfalls(
        Quota $quota,
        array $held,
        array $used,
        Package $package,
        array $addons,
    ): array {
        $given = [];
        foreach (self::allocations($package, $addons) as $quantities) {
            $shortfalls = [];
            foreach ($quantities as $itemCode => $quantity) {
                $item = $quota->item($itemCode);
                if ($item === null) {
                    continue;
                }
                $usedQty = $used[$itemCode] ?? 0;
                $withoutThePortal = $item->remaining - $item->overAllocatedBy + max($held[$itemCode] ?? 0, $usedQty);
                $left = max(0, $withoutThePortal - max($given[$itemCode] ?? 0, $usedQty));
                if ($quantity > $left) {
                    $shortfalls[] = self::shortfall($itemCode, $quantity, $left);
                }
                $given[$itemCode] = ($given[$itemCode] ?? 0) + $quantity;
            }
            if ($shortfalls !== []) {
                return $shortfalls;
            }
        }

        return [];
    }

    /**
     * What each allocation an order makes takes of each item: the package's first, then each add-on's.
     *
     * @param list<array{Addon, int}> $addons Each add-on, with its quantity.
     *
     * @return list<array<string, int>> Quantities by item code.
     */
    private static function allocations(Package $package, array $addons): array
    {
        $allocations = [[]];
        foreach ($package->items as $item) {
            $allocations[0][$item->itemCode] = $item->includedQty;
        }
        foreach ($addons as [$addon, $quantity]) {
            $granted = [];
            foreach ($addon->items as $item) {
                $granted[$item->itemCode] = $item->grantedQty * $quantity;
            }
            $allocations[] = $granted;
        }

        return $allocations;
    }

    private static function shortfall(string $itemCode, int $requested, int $left): Warning
    {
        return new Warning($itemCode, $requested, $left, $requested - $left);
    }

    /**
     * "documents: 500 needed, 120 left (380 over)".
     */
    public static function describe(Warning $shortfall): string
    {
        return sprintf(
            '%s: %d needed, %d left (%d over)',
            $shortfall->itemCode,
            $shortfall->requested,
            $shortfall->remaining,
            $shortfall->excess,
        );
    }
}
