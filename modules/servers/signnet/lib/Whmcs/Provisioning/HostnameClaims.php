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
     * Another service on the same Sign.net server that has the address of the service asking for a portal, or comes
     * first for a portal on it. A portal a deleted service left on it does not count: it may have been deleted since,
     * which only Sign.net knows.
     */
    public function holder(ServiceLink $asking): ?ServiceLink
    {
        foreach ($this->links->withHostname($asking->hostname) as $link) {
            $isAnother = $link->serverId === $asking->serverId && $link->serviceId !== $asking->serviceId;
            $isLeftBehind = $link->isLive() && self::wasDeleted($link);
            if ($isAnother && !$isLeftBehind && self::isHeld($link) && !self::givesWay($link, $asking)) {
                return $link;
            }
        }

        return null;
    }

    /**
     * Whether a new order for the address is likely to end in a refusal: a service holds it, a deleted service left
     * a portal on it, or its portal kept it when the service was unlinked or the portal deleted.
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

    /**
     * Whether another service, on whichever server, has an unanswered call that may have made a portal on the
     * service's address.
     */
    public function hasOtherCallInDoubt(ServiceLink $asking): bool
    {
        foreach ($this->links->withHostname($asking->hostname) as $link) {
            if ($link->serviceId !== $asking->serviceId && self::isInDoubt($link)) {
                return true;
            }
        }

        return false;
    }

    private static function isHeld(ServiceLink $link): bool
    {
        return $link->isLive() || self::isInDoubt($link) || self::isWaiting($link);
    }

    /**
     * Whether a service that only waits for a portal on the address lets the asking one go first: one whose own call
     * for it was never answered, and else the older of the two. Without that, each would block the other for good.
     */
    private static function givesWay(ServiceLink $link, ServiceLink $asking): bool
    {
        $isAskingInDoubt = $asking->attemptState === ServiceLink::ATTEMPT_UNKNOWN;

        return !$link->isLive()
            && !self::isInDoubt($link)
            && ($isAskingInDoubt || $asking->serviceId < $link->serviceId);
    }

    /**
     * Whether the service's provisioning call was never answered, so it may have made a portal on the address.
     * Create or Terminate settles that, and neither can be run on a service WHMCS has deleted: its call counts only
     * while it may still be running, and after that Sign.net can tell whether the address is free.
     */
    private static function isInDoubt(ServiceLink $link): bool
    {
        return $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN
            && (!self::wasDeleted($link) || UnansweredCall::mayStillBeRunning($link));
    }

    /**
     * Whether the service has asked for a portal on the address and was not given one yet. An order WHMCS has
     * ended or deleted waits for nothing.
     */
    private static function isWaiting(ServiceLink $link): bool
    {
        return $link->state === ServiceLink::STATE_PENDING
            && !self::wasDeleted($link)
            && !in_array(WhmcsServices::status($link->serviceId), WhmcsServices::ENDED_STATUSES, true);
    }

    /** Whether WHMCS has deleted the service, and perhaps given its id to a newer one. */
    private static function wasDeleted(ServiceLink $link): bool
    {
        $service = WhmcsServices::identity($link->serviceId);

        return $service === null || !$link->isFor($service);
    }

    private static function isKeptByItsPortal(ServiceLink $link): bool
    {
        return $link->state === ServiceLink::STATE_UNLINKED || ($link->domainSetup['verified'] ?? null) === true;
    }
}
