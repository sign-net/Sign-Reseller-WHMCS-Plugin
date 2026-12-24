<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\UnansweredCall;

/**
 * A portal that outlived its WHMCS service, or may have: the service's provisioning call was never answered. When
 * Sign.net's list shows that there is no portal, nothing is left to act on.
 */
final class OrphanProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if ($case->link->isLive()) {
            return $case->isMissing() ? [] : [$case->item(
                'WHMCS service deleted, portal still live',
                [$case->hasNewerService() ? self::beforeUnlinking($case) : self::whatToDo($case)],
            )];
        }
        $doubt = $case->link->attemptState === ServiceLink::ATTEMPT_UNKNOWN ? self::doubt($case) : null;

        return $doubt === null ? [] : [$case->item('WHMCS service deleted, portal may exist', [$doubt])];
    }

    private static function beforeUnlinking(ServiceCase $case): string
    {
        return sprintf(
            'WHMCS has given the deleted service\'s id to a newer service, which leaves this portal alone. Note its '
            . 'tenant id, %2$s, before you click "Unlink (keeps the portal)" on service #%1$d: after that, WHMCS '
            . 'lists the portal nowhere. Then delete the portal in your Sign.net console, or link it to another '
            . 'service.%3$s',
            $case->link->serviceId,
            (string) $case->link->tenantId,
            OrphanedLinkException::ifOnlyTheDateChanged($case->link, $case->service),
        );
    }

    private static function whatToDo(ServiceCase $case): string
    {
        return sprintf(
            'Delete the portal (tenant %s) in your Sign.net console, or link it to another service.',
            (string) $case->link->tenantId,
        );
    }

    /**
     * What is known of the portal the deleted service's unanswered call may have made; null once Sign.net's list
     * shows that it made none, or that a service manages the portal on its address.
     */
    private static function doubt(ServiceCase $case): ?string
    {
        $portal = $case->portals?->onAddress($case->link->hostname);

        return match (true) {
            $case->portals === null => 'Sign.net never answered the call that was to make its portal, so there may be '
                . 'one which no service manages. Look for its address in your Sign.net console: if it is there, '
                . 'delete it, or link it to another service.',
            $portal === null => UnansweredCall::mayStillBeRunning($case->link) ? sprintf(
                'Sign.net has not answered the call that was to make its portal, and may still make it. Open this '
                . 'page again after %s UTC.',
                gmdate('Y-m-d H:i', UnansweredCall::mayRunUntil($case->link)),
            ) : null,
            $case->portals->isLinked($portal), UnansweredCall::isOlder($case->link, $portal->createdAt) => null,
            default => sprintf(
                'Sign.net never answered the call that was to make its portal. It has a portal on that address which '
                . 'no service manages (tenant %s): delete it in your Sign.net console, or link it to another service.',
                $portal->tenantId,
            ),
        };
    }
}
