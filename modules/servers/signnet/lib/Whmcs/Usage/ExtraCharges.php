<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

use SignNet\ResellerApi\Model\ItemCode;

/**
 * How much of each item a portal used past its package, as WHMCS charges it: documents and notarisations month by
 * month, seats and templates as they stand.
 */
final class ExtraCharges
{
    private const HELD = [ItemCode::SEATS, ItemCode::TEMPLATES];

    /**
     * @param int $cycleStart The cycle of the last reading.
     * @param string $month The month WHMCS was last told of, as YYYY-MM.
     * @param array<string, ExtraUse> $usedUp By item code; empty until counting starts.
     * @param array<string, int> $held By item code.
     */
    public function __construct(
        private readonly int $cycleStart = 0,
        private readonly string $month = '',
        private readonly array $usedUp = [],
        private readonly array $held = [],
    ) {
    }

    /**
     * Counting starts with the first reading after the reseller chose to charge for extra use, so that nothing a
     * portal used before then is ever charged.
     *
     * @param bool $holdsItsOrder Whether the portal holds what its customer ordered. While it does not, nothing it
     *     uses is extra: a customer whose upgrade waits for the reseller's approval has paid for more than it holds.
     */
    public function after(UsageReading $reading, bool $holdsItsOrder): self
    {
        $isNewCycle = $reading->cycleStart !== $this->cycleStart;
        $usedUp = [];
        foreach (UsageReading::USED_UP as $itemCode) {
            $used = $reading->used($itemCode);
            $use = $this->usedUp[$itemCode] ?? null;
            if ($use !== null) {
                $use = ($isNewCycle ? $use->inNewCycle() : $use)->withUse($used, $reading->covered($itemCode));
                $usedUp[$itemCode] = $holdsItsOrder ? $use : $use->onHold();
            } elseif ($holdsItsOrder) {
                $usedUp[$itemCode] = ExtraUse::countingFrom($used);
            }
        }
        $held = [];
        foreach (self::HELD as $itemCode) {
            $held[$itemCode] = $holdsItsOrder ? $reading->pastPackage($itemCode) : 0;
        }

        return new self($reading->cycleStart, $this->month, $usedUp, $held);
    }

    /**
     * Once nobody has a seat on the portal and it has no templates, as when it was deleted. What it used up stays
     * charged.
     */
    public function withNothingHeld(): self
    {
        return new self($this->cycleStart, $this->month, $this->usedUp);
    }

    /**
     * Once WHMCS is told what of() answers for $month.
     */
    public function toldFor(string $month): self
    {
        $isNewMonth = $month !== $this->month;

        return new self($this->cycleStart, $month, array_map(
            static fn (ExtraUse $use): ExtraUse => ($isNewMonth ? $use->inNewMonth() : $use)->reported(),
            $this->usedUp,
        ), $this->held);
    }

    public function of(string $itemCode): int
    {
        return ($this->usedUp[$itemCode] ?? null)?->thisMonth() ?? $this->held[$itemCode] ?? 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'cycleStart' => $this->cycleStart,
            'month' => $this->month,
            'usedUp' => array_map(static fn (ExtraUse $use): array => $use->toArray(), $this->usedUp),
            'held' => $this->held,
        ];
    }

    /** @param array<mixed> $stored What toArray() gave. */
    public static function fromArray(array $stored): self
    {
        $usedUp = [];
        foreach (is_array($stored['usedUp'] ?? null) ? $stored['usedUp'] : [] as $itemCode => $use) {
            $usedUp[(string) $itemCode] = ExtraUse::fromArray(is_array($use) ? $use : []);
        }
        $held = [];
        foreach (is_array($stored['held'] ?? null) ? $stored['held'] : [] as $itemCode => $quantity) {
            $held[(string) $itemCode] = is_int($quantity) ? $quantity : 0;
        }

        return new self(
            is_int($stored['cycleStart'] ?? null) ? $stored['cycleStart'] : 0,
            is_string($stored['month'] ?? null) ? $stored['month'] : '',
            $usedUp,
            $held,
        );
    }
}
