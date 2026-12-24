<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;

/**
 * A portal Sign.net no longer lists, whatever else was wrong with it, or one recorded as deleted: its client may still
 * be billed for it, or Sign.net may still have it, as when its server's key was replaced with another reseller
 * account's before it was terminated.
 */
final class DeletedPortalProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        return match (true) {
            $case->isMissing() => [$case->item('Portal missing from Sign.net', [sprintf(
                'Sign.net no longer lists tenant %s: it was deleted, or moved to another reseller account. Open the '
                . 'service to see which.',
                (string) $case->link->tenantId,
            )])],
            $case->portal() !== null => [$case->item('Deleted in WHMCS, live in Sign.net', [sprintf(
                'Sign.net still lists tenant %s, so you are still billed for its package, and its users can sign in '
                . 'unless it is suspended. To delete it, click "Link existing portal" on the service, then "Allow '
                . 'deletion", and run Terminate within an hour.',
                (string) $case->link->tenantId,
            )])],
            $case->isBilled() => [$case->item(
                sprintf('Portal deleted, %s in WHMCS', $case->status),
                ['The client is still billed for a portal that no longer exists. Run Create on the service to give '
                    . 'it a new one, or Terminate to end it.'],
            )],
            default => [],
        };
    }
}
