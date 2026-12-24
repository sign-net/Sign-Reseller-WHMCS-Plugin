<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\QuotaPrivateLabel;
use SignNet\ResellerApi\Model\Utilisation;
use SignNet\ResellerApi\Model\UtilisationPrivateLabel;

/**
 * What Sign.net said of one portal's use at one moment, as quantities by item code.
 */
final class UsageReading
{
    /** Counted from nothing each cycle, with what is left carried over. The other items are held until removed. */
    public const USED_UP = [ItemCode::DOCUMENTS, ItemCode::NOTARIZATIONS];

    private const STALE_SECONDS = 10_800;

    /**
     * @param int $cycleStart Milliseconds since the Unix epoch, as Sign.net gives it.
     * @param int|null $cycleEnd When the next cycle starts; null when there is none to come.
     * @param array<string, int> $allocated What the portal's package and add-ons give it now.
     * @param array<string, int> $allocatedInCycle The most it was given at any one moment of the cycle.
     * @param array<string, int> $used
     * @param array<string, int> $carried What it had left from earlier cycles.
     * @param int $readAt Seconds since the Unix epoch.
     */
    public function __construct(
        public readonly int $cycleStart,
        public readonly ?int $cycleEnd,
        public readonly array $allocated,
        public readonly array $allocatedInCycle,
        public readonly array $used,
        public readonly array $carried,
        public readonly int $readAt,
    ) {
    }

    /**
     * @param int $cycleStart The start of $utilisation's cycle, which $inCycle is about too.
     */
    public static function of(
        int $cycleStart,
        Utilisation $utilisation,
        UtilisationPrivateLabel $label,
        QuotaPrivateLabel $inCycle,
    ): self {
        return new self(
            $cycleStart,
            $utilisation->cycleEnd,
            $label->allocated,
            $inCycle->allocatedInPeriod,
            $label->used,
            $label->carried,
            time(),
        );
    }

    public function isStale(): bool
    {
        return self::isOverdue($this->readAt);
    }

    /** The cron reads about once an hour; past this, something keeps it from reading. */
    public static function isOverdue(int $lastReadAt): bool
    {
        return time() - $lastReadAt > self::STALE_SECONDS;
    }

    /**
     * As it stands with the package the portal holds now, so that a change to it counts before the next reading.
     * Sign.net ends what was carried over with the package that earned it.
     */
    public function withPackage(?Assignment $package): self
    {
        $allocated = $package->allocated ?? [];
        $isNew = $package === null || $package->assignedAt > $this->readAt * 1_000;
        $mostInCycle = $this->allocatedInCycle;
        foreach ($allocated as $itemCode => $quantity) {
            $mostInCycle[$itemCode] = max($quantity, $mostInCycle[$itemCode] ?? 0);
        }

        return new self(
            $this->cycleStart,
            $this->cycleEnd,
            $allocated,
            $mostInCycle,
            $this->used,
            $isNew ? [] : $this->carried,
            $this->readAt,
        );
    }

    public function used(string $itemCode): int
    {
        return $this->used[$itemCode] ?? 0;
    }

    public function carried(string $itemCode): int
    {
        return $this->carried[$itemCode] ?? 0;
    }

    /**
     * How much the portal can use before it goes past its package. A cycle covers the most the portal was given in
     * it, as Sign.net charges the reseller for, so a package made smaller counts from the next cycle.
     */
    public function covered(string $itemCode): int
    {
        return in_array($itemCode, self::USED_UP, true)
            ? ($this->allocatedInCycle[$itemCode] ?? 0) + $this->carried($itemCode)
            : ($this->allocated[$itemCode] ?? 0);
    }

    public function left(string $itemCode): int
    {
        return max(0, $this->covered($itemCode) - $this->used($itemCode));
    }

    public function pastPackage(string $itemCode): int
    {
        return max(0, $this->used($itemCode) - $this->covered($itemCode));
    }

    /**
     * Whether it is time to offer the customer more: at most a fifth is left of what is used up, or no seat or
     * template is free. What the package does not give at all never runs low, nor does its only seat, which the
     * portal's owner has from the start.
     */
    public function isRunningLow(string $itemCode): bool
    {
        $covered = $this->covered($itemCode);
        if ($itemCode === ItemCode::SEATS && $covered === 1 && $this->used($itemCode) <= 1) {
            return false;
        }

        return $covered > 0 && $this->left($itemCode) * 5 <= (in_array($itemCode, self::USED_UP, true) ? $covered : 0);
    }

    /**
     * Whether the portal holds a package now. One that gives nothing at all reads as none.
     */
    public function hasPackage(): bool
    {
        return array_sum($this->allocated) > 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param array<mixed> $stored What toArray() gave.
     *
     * @throws \UnexpectedValueException When something in it is missing.
     */
    public static function fromArray(array $stored): self
    {
        if (!is_int($stored['cycleStart'] ?? null)) {
            throw new \UnexpectedValueException('The stored usage names no cycle.');
        }

        return new self(
            $stored['cycleStart'],
            is_int($stored['cycleEnd'] ?? null) ? $stored['cycleEnd'] : null,
            self::quantities($stored['allocated'] ?? null),
            self::quantities($stored['allocatedInCycle'] ?? null),
            self::quantities($stored['used'] ?? null),
            self::quantities($stored['carried'] ?? null),
            is_int($stored['readAt'] ?? null) ? $stored['readAt'] : 0,
        );
    }

    /** @return array<string, int> */
    private static function quantities(mixed $stored): array
    {
        $quantities = [];
        foreach (is_array($stored) ? $stored : [] as $itemCode => $quantity) {
            $quantities[(string) $itemCode] = is_int($quantity) ? $quantity : 0;
        }

        return $quantities;
    }
}
