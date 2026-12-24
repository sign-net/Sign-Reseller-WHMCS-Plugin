<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;

/**
 * A live portal whose WHMCS service was deleted. When Sign.net's list shows the portal is gone too, nothing is left
 * to act on.
 */
final class OrphanProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if (!$case->link->isLive() || $case->isMissing()) {
            return [];
        }

        return [$case->item(
            'WHMCS service deleted, portal still live',
            [$case->hasNewerService() ? self::beforeUnlinking($case) : self::whatToDo($case)],
        )];
    }

    private static function beforeUnlinking(ServiceCase $case): string
    {
        return sprintf(
            'WHMCS has given the deleted service\'s id to a newer service, which leaves this portal alone. Note its '
            . 'tenant id, %2$s, before you click "Unlink (keeps the portal)" on service #%1$d: after that, WHMCS '
            . 'lists the portal nowhere. Then terminate the portal in Sign.net, or link it to another service.',
            $case->link->serviceId,
            (string) $case->link->tenantId,
        );
    }

    private static function whatToDo(ServiceCase $case): string
    {
        return $case->link->lastError ?? sprintf(
            'Terminate the portal (tenant %s) in Sign.net, or link it to another service.',
            (string) $case->link->tenantId,
        );
    }
}
