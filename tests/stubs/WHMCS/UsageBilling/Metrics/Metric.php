<?php

declare(strict_types=1);

namespace WHMCS\UsageBilling\Metrics;

use WHMCS\UsageBilling\Contracts\Metrics\MetricInterface;
use WHMCS\UsageBilling\Contracts\Metrics\UnitInterface;
use WHMCS\UsageBilling\Contracts\Metrics\UsageInterface;

final class Metric implements MetricInterface
{
    public function __construct(
        private readonly string $systemName,
        private readonly string $displayName,
        private readonly string $type,
        private readonly UnitInterface $units,
        private ?UsageInterface $usage = null,
    ) {
    }

    public function usage(): ?UsageInterface
    {
        return $this->usage;
    }

    public function withUsage(?UsageInterface $usage = null): static
    {
        $metric = clone $this;
        $metric->usage = $usage;

        return $metric;
    }

    public function units(): UnitInterface
    {
        return $this->units;
    }

    public function systemName(): string
    {
        return $this->systemName;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }

    public function type(): string
    {
        return $this->type;
    }
}
