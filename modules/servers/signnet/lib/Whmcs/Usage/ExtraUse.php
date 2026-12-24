<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

/**
 * What a portal used of one item past its package, told to WHMCS month by month so that no unit is charged twice.
 *
 * Sign.net counts documents and notarisations over the reseller's cycle, while WHMCS keeps one figure for each
 * calendar month and charges it once the month is over. A cycle can span months, and a month cycles, so this
 * keeps what each month was told, and gives the next month only what came after.
 */
final class ExtraUse
{
    /**
     * @param int $free How much of this cycle's use is never charged: what came before counting started, and what the
     *     portal still had when it was used. A new package ends what was carried over, not that.
     * @param int $extra The rest of this cycle's use, at the last reading. It falls when the package grows, or Sign.net
     *     carries more over.
     * @param int $owed What ended cycles came to, less what ended months were told: below 0 once those were told more
     *     than there turned out to be, which later use then makes up for.
     * @param int $reported What WHMCS was last told for this month.
     */
    public function __construct(
        private readonly int $free = 0,
        private readonly int $extra = 0,
        private readonly int $owed = 0,
        private readonly int $reported = 0,
    ) {
    }

    /**
     * Counting that starts now: what was used before is never charged.
     */
    public static function countingFrom(int $used): self
    {
        return new self($used);
    }

    /**
     * @param int $used What the portal used this cycle.
     * @param int $covered How much it can use before it goes past its package.
     */
    public function withUse(int $used, int $covered): self
    {
        $free = max($this->free, min($used, $covered));

        return new self($free, max(0, $used - $free), $this->owed, $this->reported);
    }

    /**
     * While an order waits, nothing more of this cycle is charged. What ended months were told of it stands.
     */
    public function onHold(): self
    {
        return new self($this->free, min($this->extra, max(0, -$this->owed)), $this->owed, $this->reported);
    }

    /**
     * Once Sign.net starts counting from nothing again.
     */
    public function inNewCycle(): self
    {
        return new self(0, 0, $this->owed + $this->extra, $this->reported);
    }

    /**
     * Once WHMCS starts a new month: what it was told for the last one is that month's.
     */
    public function inNewMonth(): self
    {
        return new self($this->free, $this->extra, $this->owed - $this->reported);
    }

    public function reported(): self
    {
        return new self($this->free, $this->extra, $this->owed, $this->thisMonth());
    }

    public function thisMonth(): int
    {
        return max(0, $this->owed + $this->extra);
    }

    /** @return array{int, int, int, int} */
    public function toArray(): array
    {
        return [$this->free, $this->extra, $this->owed, $this->reported];
    }

    /** @param array<mixed> $stored What toArray() gave. */
    public static function fromArray(array $stored): self
    {
        return new self(...array_map('intval', array_slice(array_values($stored), 0, 4)));
    }
}
