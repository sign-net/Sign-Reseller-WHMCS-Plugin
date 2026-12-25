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
            return $this->withDateOf($service, $link);
        }
        if ($link->isLive()) {
            throw new OrphanedLinkException($link, $service);
        }

        return null;
    }

    /** Keeps the registration date the service has now: it tells the service from a newer one given its id. */
    private function withDateOf(ServiceIdentity $service, ServiceLink $link): ServiceLink
    {
        $now = $link->with(['registeredOn' => $service->registeredOn ?? $link->registeredOn]);
        $this->saveChanges($link, $now);

        return $now;
    }

    public function findByTenant(string $tenantId): ?ServiceLink
    {
        $row = Rows::first(Capsule::table(Schema::SERVICES)->where('tenant_id', $tenantId));

        return $row === null ? null : ServiceLink::fromRow($row);
    }

    /** The same, which no other request can change until the transaction it is read in ends. */
    public function lockByTenant(string $tenantId): ?ServiceLink
    {
        $row = Rows::first(Capsule::table(Schema::SERVICES)->where('tenant_id', $tenantId)->lockForUpdate());

        return $row === null ? null : ServiceLink::fromRow($row);
    }

    /** @return list<ServiceLink> Every link that names $hostname, on any server and in any state. */
    public function withHostname(string $hostname): array
    {
        return array_map(
            [ServiceLink::class, 'fromRow'],
            Rows::all(Capsule::table(Schema::SERVICES)->where('hostname', $hostname)->orderBy('service_id')),
        );
    }

    /** @return list<ServiceLink> */
    public function all(): array
    {
        return array_map(
            [ServiceLink::class, 'fromRow'],
            Rows::all(Capsule::table(Schema::SERVICES)->orderBy('service_id')),
        );
    }

    /** @return array<string, ServiceLink> The links to live portals whose services are on the server, by tenant id. */
    public function liveOnServer(int $serverId): array
    {
        $services = Capsule::table('tblhosting')->where('server', $serverId)->select('id');
        $live = [];
        foreach (Rows::all(Capsule::table(Schema::SERVICES)->whereIn('service_id', $services)) as $row) {
            $link = ServiceLink::fromRow($row);
            if ($link->isLive()) {
                $live[(string) $link->tenantId] = $link;
            }
        }

        return $live;
    }

    /** @return list<string> The tenant ids of the deleted portals whose services, on the server, WHMCS still bills. */
    public function deletedYetBilled(int $serverId): array
    {
        $services = Capsule::table('tblhosting')
            ->where('server', $serverId)
            ->whereIn('domainstatus', WhmcsServices::BILLED_STATUSES)
            ->select('id');

        return array_map(
            static fn (array $row): string => (string) $row['tenant_id'],
            Rows::all(Capsule::table(Schema::SERVICES)
                ->whereIn('service_id', $services)
                ->where('state', ServiceLink::STATE_TERMINATED)
                ->whereNotNull('tenant_id')),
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
     * Saves only what differs between the link as it was read and as it is now, for work that waited for Sign.net
     * in between: another request may have changed the link meanwhile, and what it saved must stay. So nothing is
     * saved once the link names another portal, or once a value to change is no longer the one that was read.
     */
    public function saveChanges(ServiceLink $read, ServiceLink $now): void
    {
        $before = $read->toRow();
        $changes = array_diff_assoc($now->toRow(), $before);
        if ($changes === []) {
            return;
        }
        Capsule::table(Schema::SERVICES)
            ->where('service_id', $read->serviceId)
            ->where('tenant_id', $read->tenantId)
            ->where(array_intersect_key($before, $changes))
            ->update($changes + ['updated_at' => time()]);
    }

    /**
     * Saves the link of a service that takes over a portal made before. No other link speaks for that portal from
     * then on: one that still names it, such as a deleted service's, is unlinked, and one it was unlinked from gives
     * up its address, which would otherwise count as taken even after the portal is deleted.
     *
     * @param ServiceLink|null $former What lockByTenant() read, in the same transaction.
     */
    public function takeOver(ServiceLink $link, ?ServiceLink $former): void
    {
        if ($former !== null) {
            // One that waits for a new portal has no tenant id once it is read, whatever version 1.1.0 left there.
            $this->save($former->isLinked() ? $former->unlinked() : $former);
        }
        Capsule::table(Schema::SERVICES)
            ->where('hostname', $link->hostname)
            ->where('state', ServiceLink::STATE_UNLINKED)
            ->where('service_id', '!=', $link->serviceId)
            ->update(['hostname' => '']);
        $this->save($link);
    }

    /**
     * Records that the link's portal was deleted. Only a link that still names that portal is changed: a page
     * may have read the link before Create gave the service a new portal, and must not undo that. The link is read
     * again first, to keep what other requests saved while this one waited for Sign.net.
     *
     * @return bool Whether this call recorded it, rather than one before it.
     */
    public function saveDeletion(ServiceLink $link): bool
    {
        $now = $this->find($link->serviceId) ?? $link;

        return Capsule::table(Schema::SERVICES)
            ->where('service_id', $link->serviceId)
            ->where('tenant_id', $link->tenantId)
            ->where('state', '!=', ServiceLink::STATE_TERMINATED)
            ->update($now->withDeletedPortal()->with(['updatedAt' => time()])->toRow()) > 0;
    }
}
