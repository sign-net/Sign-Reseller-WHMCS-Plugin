<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\Warning;

/**
 * Whether what a portal is to hold fits what is left of the reseller's allowance.
 *
 * A portal takes from the allowance the greater of what it holds and what it used, so a change takes
 * more of it only where the new plan goes past both. Sign.net itself, asked to allocate, sets the whole
 * new quantity against what is left once the portal's own use is taken off, which counts that use twice.
 * It therefore also asks to confirm changes that fit, and this check, not the question, decides.
 */
final class Allowance
{
    /** @var array<string, int> What the portal used in the reseller's cycle, by item code. */
    private readonly array $used;

    /**
     * @param string $tenantId The portal; '' for one that is still to be made.
     * @param array<string, int> $held What the portal held when $quota was read, by item code.
     *
     * @throws PlanException When Sign.net has put the reseller on no plan, so nothing can be assigned.
     */
    public function __construct(
        private readonly Quota $quota,
        private readonly string $tenantId = '',
        private readonly array $held = [],
    ) {
        if (!$quota->hasPlan()) {
            throw new PlanException(
                'Sign.net has not put your reseller account on a plan yet, so no package can be assigned. '
                . 'Contact Sign.net.',
            );
        }
        $this->used = $quota->privateLabel($tenantId)->actual ?? [];
    }

    /**
     * What the portal would take past the allowance by holding $planned.
     *
     * @param array<string, int> $planned By item code.
     * @param array<string, int> $before What it held before the change began, by item code. An item it is to
     *     have no more of than that is never short, even while the reseller is past the allowance.
     *
     * @return list<Warning> One per item that does not fit.
     */
    public function shortfalls(array $planned, array $before = []): array
    {
        $shortfalls = [];
        foreach ($this->withOwnersSeat($planned) as $itemCode => $quantity) {
            $item = $this->quota->item($itemCode);
            $spare = $item === null ? 0 : $item->remaining - $item->overAllocatedBy;
            $used = $this->used[$itemCode] ?? 0;
            $needed = max($quantity, $used);
            $room = $spare + max($this->held[$itemCode] ?? 0, $used);
            if ($needed > $room && $needed > max($before[$itemCode] ?? 0, $used)) {
                $left = max(0, $room);
                $shortfalls[] = new Warning(
                    $itemCode,
                    $needed,
                    $left,
                    $needed - $left,
                    $item?->overageBundleSize,
                );
            }
        }

        return $shortfalls;
    }

    /**
     * What a portal still to be made takes: at the least a seat, which Sign.net gives its owner whatever the
     * package gives. A plan that neither includes seats nor bills them leaves nothing to go past.
     *
     * @param array<string, int> $planned By item code.
     *
     * @return array<string, int>
     */
    private function withOwnersSeat(array $planned): array
    {
        $seats = $this->quota->item(ItemCode::SEATS);
        $isCounted = $seats !== null && ($seats->includedQty > 0 || (int) $seats->overageBundleSize > 0);
        if ($this->tenantId === '' && $isCounted) {
            $planned[ItemCode::SEATS] = max(1, $planned[ItemCode::SEATS] ?? 0);
        }

        return $planned;
    }

    /**
     * "documents: 500 needed, 120 left (380 over, billed in bundles of 100); seats: 10 needed, 4 left (6 over, not
     * billed)".
     *
     * @param list<Warning> $shortfalls
     */
    public static function describe(array $shortfalls): string
    {
        return implode('; ', array_map(static fn (Warning $shortfall): string => sprintf(
            '%s: %d needed, %d left (%d over%s)',
            $shortfall->itemCode,
            $shortfall->requested,
            $shortfall->remaining,
            $shortfall->excess,
            match ($shortfall->bundleSize) {
                null => '',
                0 => ', not billed',
                default => ', billed in bundles of ' . $shortfall->bundleSize,
            },
        ), $shortfalls));
    }
}
