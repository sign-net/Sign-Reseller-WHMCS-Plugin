<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;

/**
 * Portals that do not open on their address. That no longer matters once WHMCS has ended the service.
 */
final class AddressProblems
{
    /** How long a client has to connect a new portal's address before the dashboard says that they have not. */
    private const SECONDS_TO_CONNECT = 3 * 86400;

    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if (!$case->link->isLive() || $case->hasEnded()) {
            return [];
        }

        return match (true) {
            ($case->link->domainSetup['attached'] ?? null) === false => [self::notAttached($case)],
            self::wasNeverConnected($case, $case->portal()) => [self::neverConnected($case)],
            default => [],
        };
    }

    private static function notAttached(ServiceCase $case): AttentionItem
    {
        return $case->item('Portal address not attached yet', [sprintf(
            'Sign.net has not attached %s to its hosting yet, so the portal does not open.',
            $case->link->hostname,
        )]);
    }

    private static function wasNeverConnected(ServiceCase $case, ?PrivateLabelSummary $portal): bool
    {
        return $portal !== null
            && $case->status === 'Active'
            && !$portal->isSuspended()
            && $portal->isHostVerified === false
            && ($case->link->domainSetup['verified'] ?? false) !== true
            && $portal->createdAt !== null
            && time() - intdiv($portal->createdAt, 1000) > self::SECONDS_TO_CONNECT;
    }

    /**
     * Sign.net's list goes by what it recorded, which may be nothing for a portal older than that record. Opening
     * the service makes it look at the address again.
     */
    private static function neverConnected(ServiceCase $case): AttentionItem
    {
        return $case->item('Portal address never connected', [sprintf(
            'Sign.net has no record that %s ever pointed to the portal, so its people may be unable to open it. Open '
            . 'the service: Sign.net then checks the address again, and the page shows any DNS record the client '
            . 'still has to add.',
            $case->link->hostname,
        )]);
    }
}
