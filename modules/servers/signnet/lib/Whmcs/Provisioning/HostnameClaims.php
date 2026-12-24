<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;

/**
 * Which portal addresses WHMCS's services hold, so an order for one is caught before Sign.net is asked for it, or
 * before the customer pays. Sign.net has the last word: it refuses an address a portal has, and for good one a
 * deleted portal had once its domain was connected.
 */
final class HostnameClaims
{
    public function __construct(private readonly ServiceRepository $links)
    {
    }

    /**
     * Another service on the same Sign.net server that has the address, or is waiting for a portal on it.
     */
    public function holder(string $hostname, int $serverId, int $exceptServiceId): ?ServiceLink
    {
        foreach ($this->links->withHostname($hostname) as $link) {
            if ($link->serverId === $serverId && $link->serviceId !== $exceptServiceId && self::isHeld($link)) {
                return $link;
            }
        }

        return null;
    }

    /**
     * Whether a new order for the address is known to end in a refusal: a service holds it, or its portal kept it
     * when the service was unlinked or the portal deleted.
     */
    public function isTaken(string $hostname): bool
    {
        foreach ($this->links->withHostname($hostname) as $link) {
            if (self::isHeld($link) || self::isKeptByItsPortal($link)) {
                return true;
            }
        }

        return false;
    }

    private static function isHeld(ServiceLink $link): bool
    {
        return $link->isLive() || $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN || self::isWaiting($link);
    }

    /**
     * Whether the service has asked for a portal on the address and was not given one yet. An order WHMCS has
     * ended or deleted waits for nothing.
     */
    private static function isWaiting(ServiceLink $link): bool
    {
        if ($link->state !== ServiceLink::STATE_PENDING) {
            return false;
        }
        $status = WhmcsServices::status($link->serviceId);

        return $status !== null
            && !in_array($status, WhmcsServices::ENDED_STATUSES, true)
            && $link->isForOrder(WhmcsServices::orderId($link->serviceId));
    }

    private static function isKeptByItsPortal(ServiceLink $link): bool
    {
        return $link->state === ServiceLink::STATE_UNLINKED || ($link->domainSetup['verified'] ?? null) === true;
    }
}
