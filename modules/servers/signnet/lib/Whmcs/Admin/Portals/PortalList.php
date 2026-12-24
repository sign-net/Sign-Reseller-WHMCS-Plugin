<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use Illuminate\Database\Query\Builder;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceIdentity;
use SignNet\Whmcs\Db\ServiceLink;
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

    private static function livePortals(): Builder
    {
        return Capsule::table(Schema::SERVICES . ' as links')
            ->join('tblhosting as hosting', 'hosting.id', '=', 'links.service_id')
            ->whereNotNull('links.tenant_id')
            ->where('links.state', '!=', ServiceLink::STATE_TERMINATED)
            ->select(
                'links.*',
                'hosting.userid',
                'hosting.domainstatus',
                'hosting.orderid as hosting_orderid',
                'hosting.regdate as hosting_regdate',
                'hosting.username as hosting_username',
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

        return $link->isFor(ServiceIdentity::fromRow($row, 'hosting_'))
            ? new ListedPortal($link, (int) $row['userid'], (string) $row['domainstatus'], $use)
            : null;
    }
}
