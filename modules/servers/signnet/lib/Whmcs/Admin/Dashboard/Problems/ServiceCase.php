<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceIdentity;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;

/**
 * A service the plugin made a portal for, or tried to, with what WHMCS and Sign.net say of it as the dashboard
 * opens.
 */
final class ServiceCase
{
    /**
     * @param int|null $clientId The client of the WHMCS service that has the link's service id; null when none has.
     * @param string $status That service's status in WHMCS.
     * @param ServiceIdentity $service What tells that service from another that had its id.
     * @param string|null $soldPackageId The Sign.net package that service's product sells; null when it sells none.
     * @param ServerPortals|null $portals Sign.net's portals on the server the link's portal is on; null when they
     *     could not be read.
     */
    public function __construct(
        public readonly ServiceLink $link,
        private readonly ?int $clientId,
        public readonly string $status,
        public readonly ServiceIdentity $service,
        public readonly ?string $soldPackageId,
        public readonly ?ServerPortals $portals,
    ) {
    }

    /** Whether WHMCS has deleted the service the link was made for, and perhaps given its id to a newer one. */
    public function hasLostItsService(): bool
    {
        return $this->clientId === null || !$this->link->isFor($this->service);
    }

    /** Whether WHMCS has given the deleted service's id to a newer service. */
    public function hasNewerService(): bool
    {
        return $this->clientId !== null && $this->hasLostItsService();
    }

    public function isBilled(): bool
    {
        return in_array($this->status, WhmcsServices::BILLED_STATUSES, true);
    }

    public function hasEnded(): bool
    {
        return in_array($this->status, WhmcsServices::ENDED_STATUSES, true);
    }

    /** The link's portal in Sign.net's list; null when it is not there, or the list could not be read. */
    public function portal(): ?PrivateLabelSummary
    {
        return $this->portals?->find((string) $this->link->tenantId);
    }

    /** Whether Sign.net's list was read and does not have the portal the link manages. */
    public function isMissing(): bool
    {
        return $this->link->isLive() && $this->portals !== null && $this->portal() === null;
    }

    /** Whether the portal is suspended, as far as Sign.net, or else the plugin, knows. */
    public function isSuspended(): bool
    {
        return $this->portal()?->isSuspended() ?? $this->link->state === ServiceLink::STATE_SUSPENDED;
    }

    /**
     * @param list<string> $details
     */
    public function item(string $problem, array $details): AttentionItem
    {
        return new AttentionItem(
            $problem,
            $details,
            $this->link->serviceId,
            $this->clientId,
            $this->link->hostname,
        );
    }
}
