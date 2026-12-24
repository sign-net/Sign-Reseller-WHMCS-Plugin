<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\Whmcs\Db\Cache;

/**
 * Says in the activity log why a page could not show a service's portal, which the customer's page
 * does not. At most once an hour for each service: a page can be opened any number of times.
 */
final class PageFailureLog
{
    private const INTERVAL_SECONDS = 3_600;

    /**
     * @param string $page What the page is called, completing "the … could not show the portal".
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public static function note(string $page, array $params, string $reason): void
    {
        $serviceId = (int) ($params['serviceid'] ?? 0);
        $message = sprintf('Sign.net: the %s could not show the portal of service #%d: %s', $page, $serviceId, $reason);
        try {
            if (self::isDue($serviceId)) {
                logActivity($message, (int) ($params['userid'] ?? 0));
            }
        } catch (\Throwable) {
            // With no log to write to, the page still opens, without its portal.
        }
    }

    private static function isDue(int $serviceId): bool
    {
        try {
            return Cache::claim('page-failure:' . $serviceId, self::INTERVAL_SECONDS);
        } catch (\PDOException) {
            // The table that holds the claims may be what failed the page, which needs saying the more.
            return true;
        }
    }
}
