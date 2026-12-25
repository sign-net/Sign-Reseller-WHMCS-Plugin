<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\UnansweredCall;

/**
 * A portal no service in WHMCS can manage any more, or one that may exist: the service's provisioning call was never
 * answered. When Sign.net's list shows that there is no portal, nothing is left to act on.
 */
final class OrphanProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        $service = $case->isServiceDeleted()
            ? 'WHMCS service deleted'
            : 'WHMCS service not on a Sign.net product';
        $isLive = $case->link->isLive() ? !$case->isMissing() : $case->portal() !== null;
        if ($isLive) {
            return [$case->item($service . ', portal still live', [self::whatToDo($case)])];
        }
        $doubt = $case->link->attemptState === ServiceLink::ATTEMPT_UNKNOWN ? self::doubt($case) : null;

        return $doubt === null ? [] : [$case->item($service . ', portal may exist', [$doubt])];
    }

    private static function whatToDo(ServiceCase $case): string
    {
        return match (true) {
            // Recorded as deleted, so nothing is left to unlink.
            !$case->link->isLive() => self::onceUnlinked($case),
            $case->hasNewerService() => self::beforeUnlinking($case),
            $case->isServiceDeleted(), $case->hasEnded() => self::onceUnlinked($case),
            default => sprintf(
                'The service still has this portal (tenant %s), and you are billed for its package, but the service\'s '
                . 'product gives it none of the buttons that manage a portal. Move the service to a product that sells '
                . 'one of your packages, or delete the portal in your Sign.net console.',
                (string) $case->link->tenantId,
            ),
        };
    }

    private static function beforeUnlinking(ServiceCase $case): string
    {
        return sprintf(
            'WHMCS has given the deleted service\'s id to a newer service, which leaves this portal (tenant %2$s) '
            . 'alone. Click "Unlink (keeps the portal)" on service #%1$d. Then delete the portal in your Sign.net '
            . 'console, link it to another service, or import it on the Portals tab.%3$s',
            $case->link->serviceId,
            (string) $case->link->tenantId,
            OrphanedLinkException::ifOnlyTheDateChanged($case->link, $case->service),
        );
    }

    private static function onceUnlinked(ServiceCase $case): string
    {
        return sprintf(
            'Delete the portal (tenant %s) in your Sign.net console, link it to another service, or import it on the '
            . 'Portals tab.',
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
                . 'delete it, link it to another service, or import it on the Portals tab.',
            $portal === null => UnansweredCall::mayStillBeRunning($case->link) ? sprintf(
                'Sign.net has not answered the call that was to make its portal, and may still make it. Open this '
                . 'page again after %s UTC.',
                gmdate('Y-m-d H:i', UnansweredCall::mayRunUntil($case->link)),
            ) : null,
            $case->portals->isLinked($portal), UnansweredCall::isOlder($case->link, $portal->createdAt) => null,
            default => sprintf(
                'Sign.net never answered the call that was to make its portal. It has a portal on that address which '
                . 'no service manages (tenant %s): delete it in your Sign.net console, link it to another service, or '
                . 'import it on the Portals tab.',
                $portal->tenantId,
            ),
        };
    }
}
