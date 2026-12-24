<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Provisioning\ProvisionService;

/**
 * The service page's buttons that change only what WHMCS keeps of the service. They call nothing, so they work
 * without a usable server too: after the reseller's key was revoked, or the server's record deleted.
 */
final class LinkActions
{
    public function __construct(private readonly ServiceRepository $links)
    {
    }

    /**
     * Lets one Terminate delete the portal whatever the product's setting says. It deletes nothing itself: WHMCS
     * asks an administrator to confirm Terminate, but not a module's own buttons.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     */
    public function allowDeletion(array $params): string
    {
        $link = ManagedPortal::link($this->links->forService((int) $params['serviceid']));
        $this->links->save($link->with(['deletionAllowedAt' => time()]));
        logActivity(sprintf(
            'Sign.net: deletion of the portal %s (tenant %s) was allowed for service #%d. A Terminate run within an '
                . 'hour deletes it.',
            $link->hostname,
            (string) $link->tenantId,
            $link->serviceId,
        ), (int) ($params['userid'] ?? 0));

        return ProvisionService::SUCCESS;
    }

    /**
     * Stops the service managing its portal, leaving the portal itself as it is. It also unlinks the
     * portal a deleted service left on the id WHMCS has given this one, so that this service can have
     * its own.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     */
    public function unlinkPortal(array $params): string
    {
        $link = ManagedPortal::link($this->links->find((int) $params['serviceid']));
        $this->links->save($link->with([
            'tenantId' => null,
            'state' => ServiceLink::STATE_UNLINKED,
            'attemptState' => ServiceLink::ATTEMPT_NONE,
            'packageState' => ServiceLink::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
            'suspendAttemptAt' => null,
            'whmcsSuspendedAt' => null,
            'deletionAllowedAt' => null,
        ]));
        PortalCache::forget((string) $link->tenantId);
        logActivity(sprintf(
            'Sign.net: service #%d unlinked from the portal %s (tenant %s); the portal itself was not changed.',
            $link->serviceId,
            $link->hostname,
            (string) $link->tenantId,
        ), (int) ($params['userid'] ?? 0));

        return ProvisionService::SUCCESS;
    }
}
