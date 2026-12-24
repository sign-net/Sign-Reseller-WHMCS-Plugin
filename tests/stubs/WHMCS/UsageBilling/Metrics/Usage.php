<?php

declare(strict_types=1);

namespace WHMCS\UsageBilling\Metrics;

use WHMCS\UsageBilling\Contracts\Metrics\UsageInterface;

final class Usage implements UsageInterface
{
    public function __construct(private readonly float|int $value)
    {
    }

    public function value(): float|int
    {
        return $this->value;
    }
}
