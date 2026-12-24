<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

use WHMCS\Database\Capsule;

final class ServiceRepository
{
    /**
     * The link saved under this service id, whichever service it was made for.
     */
    public function find(int $serviceId): ?ServiceLink
    {
        $row = Rows::first(Capsule::table(Schema::SERVICES)->where('service_id', $serviceId));

        return $row === null ? null : ServiceLink::fromRow($row);
    }

    /**
     * The service's link. WHMCS can give a deleted service's id to a newer service, and a link the
     * deleted service left is not the newer one's: while it manages a live portal it is refused, so
     * the newer service never takes that portal over, and otherwise the newer service has no link.
     *
     * @return ServiceLink|null With the registration date the service has now, for the next save to record.
     *
     * @throws OrphanedLinkException
     */
    public function forService(int $serviceId): ?ServiceLink
    {
        $link = $this->find($serviceId);
        $service = WhmcsServices::identity($serviceId);
        if ($link === null || $service === null) {
            return $link;
        }
        if ($link->isFor($service)) {
            return $link->with(['registeredOn' => $service->registeredOn ?? $link->registeredOn]);
        }
        if ($link->isLive()) {
            throw new OrphanedLinkException($link, $service);
        }

        return null;
    }

    public function findByTenant(string $tenantId): ?ServiceLink
    {
        $row = Rows::first(Capsule::table(Schema::SERVICES)->where('tenant_id', $tenantId));

        return $row === null ? null : ServiceLink::fromRow($row);
    }

    /** @return list<ServiceLink> Every link that names $hostname, on any server and in any state. */
    public function withHostname(string $hostname): array
    {
        return array_map(
            ServiceLink::fromRow(...),
            Rows::all(Capsule::table(Schema::SERVICES)->where('hostname', $hostname)->orderBy('service_id')),
        );
    }

    /** Whether another service has a provisioning call in doubt for `$hostname`. */
    public function hasOtherCallInDoubt(string $hostname, int $exceptServiceId): bool
    {
        return Capsule::table(Schema::SERVICES)
            ->where('hostname', $hostname)
            ->where('attempt_state', ServiceLink::ATTEMPT_UNKNOWN)
            ->where('service_id', '!=', $exceptServiceId)
            ->exists();
    }

    /** @return list<ServiceLink> */
    public function all(): array
    {
        return array_map(
            ServiceLink::fromRow(...),
            Rows::all(Capsule::table(Schema::SERVICES)->orderBy('service_id')),
        );
    }

    /**
     * Saves the link. A link saved for the first time records the WHMCS order and registration date of its
     * service.
     */
    public function save(ServiceLink $link): ServiceLink
    {
        $now = time();
        if ($link->createdAt === 0) {
            $service = WhmcsServices::identity($link->serviceId);
            $link = $link->with([
                'orderId' => $link->orderId ?? $service?->orderId,
                'registeredOn' => $link->registeredOn ?? $service?->registeredOn,
                'createdAt' => $now,
            ]);
        }
        $saved = $link->with(['updatedAt' => $now]);
        Capsule::table(Schema::SERVICES)->updateOrInsert(
            ['service_id' => $saved->serviceId],
            $saved->toRow(),
        );

        return $saved;
    }

    /**
     * Records that the link's portal was deleted. Only a link that still names that portal is changed: a page
     * may have read the link before Create gave the service a new portal, and must not undo that.
     *
     * @return bool Whether this call recorded it, rather than one before it.
     */
    public function saveDeletion(ServiceLink $link): bool
    {
        return Capsule::table(Schema::SERVICES)
            ->where('service_id', $link->serviceId)
            ->where('tenant_id', $link->tenantId)
            ->where('state', '!=', ServiceLink::STATE_TERMINATED)
            ->update($link->withDeletedPortal()->with(['updatedAt' => time()])->toRow()) > 0;
    }
}
