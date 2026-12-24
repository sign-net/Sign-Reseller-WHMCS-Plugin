<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Provisioning\TerminationGuard;

/**
 * Live portals that do not follow their WHMCS service: Sign.net and WHMCS disagree about them, they hold a
 * suspension WHMCS does not lift, or the last action on them was refused or failed.
 */
final class StatusProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if (!$case->link->isLive()) {
            return [];
        }

        return array_values(array_filter([
            $case->isMissing() ? self::missing($case) : self::mismatch($case, $case->portal()),
            self::suspendedOutside($case),
            self::lastActionFailed($case),
        ]));
    }

    private static function missing(ServiceCase $case): AttentionItem
    {
        return $case->item('Portal missing from Sign.net', [sprintf(
            'Sign.net no longer lists tenant %s: it was deleted, or moved to another reseller account. Open the '
            . 'service to see which.',
            (string) $case->link->tenantId,
        )]);
    }

    private static function mismatch(ServiceCase $case, ?PrivateLabelSummary $portal): ?AttentionItem
    {
        return match (true) {
            $portal === null => null,
            $case->status === 'Pending' && !$case->link->hasUnfinishedPlan() => $case->item(
                'Pending in WHMCS, live in Sign.net',
                ['Run Create on the service: the portal then gets the package the service sells, and WHMCS activates '
                    . 'the service and sends the client its welcome email.'],
            ),
            $case->status === 'Active' && $portal->isSuspended() => $case->item(
                'Suspended in Sign.net, Active in WHMCS',
                ['The portal was suspended outside WHMCS, possibly by Sign.net.'],
            ),
            $case->status === 'Suspended' && !$portal->isSuspended() => $case->item(
                'Suspended in WHMCS, active in Sign.net',
                ['The portal still opens for its users.'],
            ),
            $case->hasEnded() => $case->item(
                sprintf('%s in WHMCS, live in Sign.net', $case->status),
                ['The portal was not deleted, so you are still billed for its package, and its users can sign in '
                    . 'unless it is suspended. To delete it, click "Allow deletion" on the service, then run '
                    . 'Terminate within an hour.'],
            ),
            $case->status === WhmcsServices::COMPLETED => $case->item('Completed in WHMCS, live in Sign.net', [
                'WHMCS will not invoice the client for this service again, and you are still billed for its package. '
                    . 'To go on billing the client, set the product\'s Recurring Cycles Limit to 0, then the service '
                    . 'back to Active. To end the portal, click "Allow deletion" on the service, then run Terminate '
                    . 'within an hour.',
            ]),
            default => null,
        };
    }

    /**
     * A suspended service whose portal holds a suspension WHMCS did not make, which WHMCS's automatic
     * unsuspension therefore leaves in place. Once Sign.net's list shows the portal active, that
     * suspension was lifted, and the status comparison says so instead.
     */
    private static function suspendedOutside(ServiceCase $case): ?AttentionItem
    {
        $isLifted = $case->portal()?->isSuspended() === false;
        if ($case->link->suspendedOutsideAt === null || $case->status !== 'Suspended' || $isLifted) {
            return null;
        }

        return $case->item('Suspended outside WHMCS', [
            'The portal holds a suspension made outside WHMCS, so WHMCS does not lift it when the client pays. If you '
                . 'made it in the Sign.net console, lift it there, or unsuspend the service from its page in WHMCS. '
                . 'If Sign.net made it, only Sign.net can lift it.',
        ]);
    }

    /**
     * A termination the product's setting does not allow, or another action that failed. Another item says what
     * matters of a portal Sign.net no longer lists, of one Sign.net lists for a service WHMCS has ended, and of a
     * plan that was held or not applied.
     */
    private static function lastActionFailed(ServiceCase $case): ?AttentionItem
    {
        $error = $case->link->lastError;
        if ($error === null || $case->isMissing() || ($case->hasEnded() && $case->portal() !== null)) {
            return null;
        }
        if (TerminationGuard::isRefusal($error)) {
            return $case->item('Termination refused, portal still live', [
                TerminationGuard::allowance($case->link) ?? $error,
                ...($case->isSuspended() ? [] : ['Its users can still sign in. Suspending the service stops that.']),
            ]);
        }

        return $case->link->hasUnfinishedPlan() ? null : $case->item('Last action failed', [$error]);
    }
}
