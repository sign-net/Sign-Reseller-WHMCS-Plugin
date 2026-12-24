<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;

/**
 * Portals that do not open on their address. That no longer matters once WHMCS has ended the service.
 */
final class AddressProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        $isNotAttached = ($case->link->domainSetup['attached'] ?? null) === false;
        if (!$case->link->isLive() || !$isNotAttached || $case->hasEnded()) {
            return [];
        }

        return [$case->item('Portal address not attached yet', [sprintf(
            'Sign.net has not attached %s to its hosting yet, so the portal does not open.',
            $case->link->hostname,
        )])];
    }
}
