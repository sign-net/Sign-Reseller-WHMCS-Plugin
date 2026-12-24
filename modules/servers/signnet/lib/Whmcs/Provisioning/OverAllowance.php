<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\Warning;

/**
 * How far past the reseller's allowance a run may go.
 */
final class OverAllowance
{
    /**
     * @param array<string, int>|null $limits By item code, how many past the allowance; null for no limit.
     */
    private function __construct(private readonly ?array $limits)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param array<string, int> $excess By item code, how many past the allowance was approved.
     */
    public static function upTo(array $excess): self
    {
        return new self($excess);
    }

    public static function any(): self
    {
        return new self(null);
    }

    public function isUnlimited(): bool
    {
        return $this->limits === null;
    }

    /**
     * @param list<Warning> $shortfalls
     */
    public function covers(array $shortfalls): bool
    {
        foreach ($shortfalls as $shortfall) {
            if ($this->limits !== null && $shortfall->excess > ($this->limits[$shortfall->itemCode] ?? 0)) {
                return false;
            }
        }

        return true;
    }
}
