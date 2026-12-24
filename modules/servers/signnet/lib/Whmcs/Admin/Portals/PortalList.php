<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use Illuminate\Database\Query\Builder;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceIdentity;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Submitted;
use SignNet\Whmcs\Usage\PortalUse;
use WHMCS\Database\Capsule;

/**
 * The live portals WHMCS's services manage, on every Sign.net server, as the plugin last knew them.
 */
final class PortalList
{
    /**
     * @return list<ListedPortal>
     */
    public function all(): array
    {
        $uses = [];
        foreach (Rows::all(Capsule::table(Schema::USAGE)) as $row) {
            $uses[(string) $row['tenant_id']] = PortalUse::fromRow($row);
        }

        return array_values(array_filter(array_map(
            static fn (array $row): ?ListedPortal => self::portal($row, $uses[(string) $row['tenant_id']] ?? null),
            Rows::all(self::livePortals()->orderBy('links.hostname')),
        )));
    }

    /**
     * @return ListedPortal|null Null when the service manages no live portal.
     */
    public function find(int $serviceId): ?ListedPortal
    {
        $row = Rows::first(self::livePortals()->where('links.service_id', $serviceId));
        if ($row === null) {
            return null;
        }
        $use = Rows::first(Capsule::table(Schema::USAGE)->where('tenant_id', $row['tenant_id']));

        return self::portal($row, $use === null ? null : PortalUse::fromRow($use));
    }

    private static function livePortals(): Builder
    {
        return Capsule::table(Schema::SERVICES . ' as links')
            ->join('tblhosting as hosting', 'hosting.id', '=', 'links.service_id')
            ->leftJoin('tblclients as clients', 'clients.id', '=', 'hosting.userid')
            ->whereNotNull('links.tenant_id')
            ->where('links.state', '!=', ServiceLink::STATE_TERMINATED)
            ->select(
                'links.*',
                'hosting.server',
                'hosting.userid',
                'hosting.domainstatus',
                'hosting.orderid as hosting_orderid',
                'hosting.regdate as hosting_regdate',
                'hosting.username as hosting_username',
                'clients.firstname',
                'clients.lastname',
                'clients.companyname',
            );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return ListedPortal|null Null when WHMCS has deleted the service the portal was made for, and given its id to
     *     this one.
     */
    private static function portal(array $row, ?PortalUse $use): ?ListedPortal
    {
        $link = ServiceLink::fromRow($row);
        if (!$link->isFor(ServiceIdentity::fromRow($row, 'hosting_'))) {
            return null;
        }
        // WHMCS keeps its clients' names HTML-encoded, as they were typed.
        $company = Submitted::text($row, 'companyname');

        return new ListedPortal(
            $link,
            (int) $row['server'],
            (int) $row['userid'],
            $company !== ''
                ? $company
                : trim(Submitted::text($row, 'firstname') . ' ' . Submitted::text($row, 'lastname')),
            (string) $row['domainstatus'],
            $use,
        );
    }
}
