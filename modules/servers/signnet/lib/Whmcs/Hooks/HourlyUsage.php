<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Usage\UsageReader;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * Reads what portals used about once an hour, whenever WHMCS's cron runs (AfterCronJob). WHMCS itself asks only
 * twice a day, which could miss half a day's use at the end of a Sign.net cycle.
 */
final class HourlyUsage
{
    public function read(): void
    {
        Schema::ensure();
        $servers = Rows::all(
            Capsule::table('tblservers')->where('type', Version::MODULE)->where('disabled', 0)->orderBy('id'),
        );
        foreach ($servers as $server) {
            (new UsageReader((int) $server['id']))->refresh(UsageReader::HOURLY);
        }
    }
}
