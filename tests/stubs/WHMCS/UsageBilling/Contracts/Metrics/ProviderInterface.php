<?php

declare(strict_types=1);

namespace WHMCS\UsageBilling\Contracts\Metrics;

interface ProviderInterface
{
    /** @return array<MetricInterface> */
    public function metrics();

    /** @return array<string, array<MetricInterface>> */
    public function usage();

    /**
     * @param string $tenant
     *
     * @return array<MetricInterface>
     */
    public function tenantUsage($tenant);
}
