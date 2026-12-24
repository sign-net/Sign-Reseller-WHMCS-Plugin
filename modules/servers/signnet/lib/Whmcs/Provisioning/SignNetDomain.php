<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\DbTokenStore;

/**
 * Sign.net's own domain: it gives no portal an address there. Sign.net names it when an access token's console is
 * looked up, so checking an address here asks nobody. Until the first such call nothing is known, and Sign.net
 * itself refuses the address.
 */
final class SignNetDomain
{
    public static function covers(string $hostname): bool
    {
        foreach ((new DbTokenStore())->baseHosts() as $baseHost) {
            if (str_ends_with('.' . $hostname, '.' . $baseHost)) {
                return true;
            }
        }

        return false;
    }
}
