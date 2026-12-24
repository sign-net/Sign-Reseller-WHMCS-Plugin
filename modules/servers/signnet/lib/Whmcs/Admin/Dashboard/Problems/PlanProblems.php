<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\TerminationGuard;

/**
 * Live portals that do not hold the package and add-ons their service sells. A change held over the allowance is
 * listed with the orders (OrderProblems).
 */
final class PlanProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if (!$case->link->isLive() || $case->isMissing() || $case->hasEnded()) {
            return [];
        }

        return $case->link->packageState === ServiceLink::PACKAGE_FAILED ? [self::notApplied($case)] : [];
    }

    private static function notApplied(ServiceCase $case): AttentionItem
    {
        $error = $case->link->lastError;
        $hasReason = $error !== null && !TerminationGuard::isRefusal($error);

        return $case->item('Package or add-ons not applied', [
            ...($hasReason ? [$error] : []),
            $case->status === 'Pending' ? 'Run Create again on the service.' : 'Run Apply plan on the service.',
        ]);
    }
}
