<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceLink;

/**
 * Orders held over the allowance, and provisioning that failed or is in doubt.
 */
final class OrderProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        return array_values(array_filter([self::held($case), self::provisioning($case)]));
    }

    private static function held(ServiceCase $case): ?AttentionItem
    {
        if ($case->link->packageState !== ServiceLink::PACKAGE_HELD) {
            return null;
        }

        return $case->item('Order held: it would go over your Sign.net allowance', [
            ...$case->link->heldWarnings,
            'Approve going over the allowance from the service\'s module commands, or free up allowance first.',
        ]);
    }

    private static function provisioning(ServiceCase $case): ?AttentionItem
    {
        $lastError = $case->link->lastError === null ? [] : [$case->link->lastError];

        return match ($case->link->attemptState) {
            ServiceLink::ATTEMPT_FAILED => $case->item('Provisioning failed', $lastError),
            ServiceLink::ATTEMPT_UNKNOWN => $case->item('Provisioning in doubt', $case->hasEnded() ? [
                'Sign.net\'s answer never arrived, so a portal may exist. Run Terminate on the service: it looks for '
                    . 'that portal. Create would make one if there is none.',
            ] : [
                ...$lastError,
                'Sign.net\'s answer never arrived. Run Create again on the service: it adopts the portal if '
                    . 'Sign.net made it.',
            ]),
            default => null,
        };
    }
}
