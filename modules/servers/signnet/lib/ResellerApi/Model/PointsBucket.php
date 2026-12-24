<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * What one points pool holds of one item. Units are what is held; points are those units at Sign.net's rate, which
 * Sign.net can change without anything being used.
 */
final class PointsBucket
{
    /**
     * @param int $units Below zero once more was used than the pool held.
     * @param array<string, int> $activity Units moved since the cycle began, by kind of movement (Grant, Transfer,
     *     Consume, ...). What left the pool is negative.
     * @param int|null $carried How many of $units earlier cycles left; null for an item that is held rather than
     *     used up, which never carries over.
     * @param int|null $nextLapseUnits How many of $carried lapse next; null when nothing is due to.
     * @param int|null $nextLapseAt When they do, in milliseconds since the Unix epoch.
     */
    public function __construct(
        public readonly string $itemCode,
        public readonly int $units,
        public readonly int $pointsPerUnit,
        public readonly int $points,
        public readonly array $activity,
        public readonly ?int $carried,
        public readonly ?int $nextLapseUnits,
        public readonly ?int $nextLapseAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);
        $nextLapse = $payload->objectOrNull('nextLapse');

        return new self(
            $payload->string('itemCode'),
            $payload->int('units'),
            $payload->int('pointsPerUnit'),
            $payload->int('points'),
            $payload->intMap('activity'),
            $payload->intOrNull('carried'),
            $nextLapse?->int('units'),
            $nextLapse?->int('at'),
        );
    }

    /**
     * What this cycle put into the pool, which Sign.net measures what is left against.
     */
    public function creditedThisCycle(): int
    {
        return ($this->activity['Grant'] ?? 0)
            + max(0, $this->activity['Transfer'] ?? 0)
            + ($this->activity['Overage'] ?? 0)
            + max(0, $this->activity['Adjust'] ?? 0);
    }
}
