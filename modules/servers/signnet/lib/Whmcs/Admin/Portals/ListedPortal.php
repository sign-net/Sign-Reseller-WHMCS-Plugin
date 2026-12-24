<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Usage\PortalUse;

/**
 * A live portal with the WHMCS service that manages it.
 */
final class ListedPortal
{
    /**
     * @param PortalUse|null $use Null until the cron has read what the portal uses.
     */
    public function __construct(
        public readonly ServiceLink $link,
        public readonly int $clientId,
        public readonly string $whmcsStatus,
        public readonly ?PortalUse $use,
    ) {
    }
}
