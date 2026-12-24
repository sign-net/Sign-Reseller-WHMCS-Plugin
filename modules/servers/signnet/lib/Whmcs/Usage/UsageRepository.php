<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

final class UsageRepository
{
    /** Null when nothing is kept of the portal, or what is kept cannot be read. */
    public function find(string $tenantId): ?PortalUse
    {
        $row = Rows::first(Capsule::table(Schema::USAGE)->where('tenant_id', $tenantId));

        return $row === null ? null : PortalUse::fromRow($row);
    }

    public function save(PortalUse $use): void
    {
        Capsule::table(Schema::USAGE)->updateOrInsert(['tenant_id' => $use->tenantId], $use->toRow());
    }

    /**
     * Forgets a portal, so that counting starts afresh should a service manage it again.
     */
    public function forget(string $tenantId): void
    {
        Capsule::table(Schema::USAGE)->where('tenant_id', $tenantId)->delete();
    }
}
