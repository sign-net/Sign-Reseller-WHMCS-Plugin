<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\ResellerApi\Model\PrivateLabelSummary;

/**
 * Sign.net's list of the portals on one WHMCS server, and which of them the plugin has a link to.
 */
final class ServerPortals
{
    /** @var array<array-key, PrivateLabelSummary> By tenant id. */
    private readonly array $byTenant;

    /**
     * @param list<PrivateLabelSummary> $portals
     * @param list<string> $linkedTenants The tenant ids of the portals the plugin has a link to, on any server.
     */
    public function __construct(array $portals, private readonly array $linkedTenants)
    {
        $byTenant = [];
        foreach ($portals as $portal) {
            $byTenant[$portal->tenantId] = $portal;
        }
        $this->byTenant = $byTenant;
    }

    public function find(string $tenantId): ?PrivateLabelSummary
    {
        return $this->byTenant[$tenantId] ?? null;
    }

    public function onAddress(string $hostname): ?PrivateLabelSummary
    {
        foreach ($this->byTenant as $portal) {
            if ($portal->primaryHost === $hostname) {
                return $portal;
            }
        }

        return null;
    }

    public function isLinked(PrivateLabelSummary $portal): bool
    {
        return in_array($portal->tenantId, $this->linkedTenants, true);
    }
}
