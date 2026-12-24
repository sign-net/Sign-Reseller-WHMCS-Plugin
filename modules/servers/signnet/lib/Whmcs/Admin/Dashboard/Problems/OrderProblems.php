<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceLink;

/**
 * Orders held over the allowance, and provisioning that failed or is in doubt. Of a service WHMCS has ended only
 * the doubt matters: nobody waits for its order any more, but a portal may exist.
 */
final class OrderProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        return array_values(array_filter(
            $case->hasEnded() ? [self::inDoubt($case)] : [self::held($case), self::failed($case), self::inDoubt($case)],
        ));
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

    /**
     * An order Sign.net refused, or one the plugin refused before asking Sign.net, as for a product without a
     * package.
     */
    private static function failed(ServiceCase $case): ?AttentionItem
    {
        $link = $case->link;
        $wasNeverSent = !$link->isLive()
            && $link->attemptState === ServiceLink::ATTEMPT_NONE
            && $link->packageState !== ServiceLink::PACKAGE_HELD
            && $link->lastError !== null;

        return $link->attemptState === ServiceLink::ATTEMPT_FAILED || $wasNeverSent
            ? $case->item('Provisioning failed', self::lastError($case))
            : null;
    }

    private static function inDoubt(ServiceCase $case): ?AttentionItem
    {
        if ($case->link->attemptState !== ServiceLink::ATTEMPT_UNKNOWN) {
            return null;
        }

        return $case->item('Provisioning in doubt', $case->hasEnded() ? [
            'Sign.net\'s answer never arrived, so a portal may exist. Run Terminate on the service: it looks for '
                . 'that portal. Create would make one if there is none.',
        ] : [
            ...self::lastError($case),
            'Sign.net\'s answer never arrived. Run Create again on the service: it adopts the portal if Sign.net '
                . 'made it.',
        ]);
    }

    /**
     * @return list<string>
     */
    private static function lastError(ServiceCase $case): array
    {
        return $case->link->lastError === null ? [] : [$case->link->lastError];
    }
}
