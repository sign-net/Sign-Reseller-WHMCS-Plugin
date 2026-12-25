<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Import\PortalImport;

/**
 * Orders held over the allowance, provisioning that failed or is in doubt, imports that are not finished, and owners
 * who were not emailed. Of a service WHMCS has ended only the doubt matters: nobody waits for its order any more, but
 * a portal may exist.
 */
final class OrderProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        return array_values(array_filter($case->hasEnded() ? [self::inDoubt($case)] : [
            self::held($case),
            self::failed($case),
            self::inDoubt($case),
            self::ownerNotEmailed($case),
        ]));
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
     * package, or one whose import is running or has stopped. Once an order is held, that is what it waits for.
     */
    private static function failed(ServiceCase $case): ?AttentionItem
    {
        $link = $case->link;
        $wasNeverSent = !$link->isLive()
            && $link->attemptState === ServiceLink::ATTEMPT_NONE
            && $link->lastError !== null;
        $hasFailed = $link->attemptState === ServiceLink::ATTEMPT_FAILED || $wasNeverSent;
        $problem = PortalImport::isUnfinished($link) ? 'Import not finished' : 'Provisioning failed';

        return $hasFailed && $link->packageState !== ServiceLink::PACKAGE_HELD
            ? $case->item($problem, self::lastError($case))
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
            'Sign.net\'s answer never arrived. Create looks for the portal first, and adopts it if Sign.net made it.',
        ]);
    }

    private static function ownerNotEmailed(ServiceCase $case): ?AttentionItem
    {
        return $case->link->awaitsOwnerInvite($case->status) ? $case->item('The owner was not emailed', [
            'The portal was created, but Sign.net could not send its owner the set-password email. Click "Resend '
                . 'owner invite" on the service.',
        ]) : null;
    }

    /**
     * @return list<string>
     */
    private static function lastError(ServiceCase $case): array
    {
        return $case->link->lastError === null ? [] : [$case->link->lastError];
    }
}
