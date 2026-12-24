<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Usage\PortalUse;

/**
 * A live portal with the WHMCS service that manages it.
 */
final class ListedPortal
{
    /**
     * @param int $serverId The server the service is on, whose reseller account the portal is in.
     * @param PortalUse|null $use Null until the cron has read what the portal uses.
     */
    public function __construct(
        public readonly ServiceLink $link,
        public readonly int $serverId,
        public readonly int $clientId,
        public readonly string $clientName,
        public readonly string $whmcsStatus,
        public readonly ?PortalUse $use,
    ) {
    }

    /**
     * How many people the portal's package has seats for; null until the cron has read it.
     */
    public function seats(): ?int
    {
        return $this->use?->reading->covered(ItemCode::SEATS);
    }
}
