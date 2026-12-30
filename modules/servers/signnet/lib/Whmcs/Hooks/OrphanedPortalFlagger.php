<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

/**
 * Keeps the link of a WHMCS service that is deleted (ServiceDelete) as the deleted service's, so no newer
 * service WHMCS gives the same id takes it for its own. Warns when its portal is still live, or may be because
 * Sign.net never answered the call that was to make it: nothing would bill or terminate it any more, and the
 * dashboard lists it.
 */
final class OrphanedPortalFlagger
{
    /**
     * @param array<string, mixed> $vars ServiceDelete's parameters: serviceid and userid.
     */
    public function flag(array $vars): void
    {
        // A service can be deleted before any module call or addon page has made the tables.
        Schema::ensure();
        $services = new ServiceRepository();
        $serviceId = $vars['serviceid'] ?? null;
        $link = is_numeric($serviceId) ? $services->find((int) $serviceId) : null;
        if ($link === null) {
            return;
        }
        $warning = self::warning($link);
        if ($warning !== null) {
            $clientId = $vars['userid'] ?? null;
            logActivity('Sign.net: ' . $warning, is_numeric($clientId) ? (int) $clientId : 0);
        }
        $services->saveChanges($link, $link->with(['orderId' => ServiceLink::ORDER_OF_DELETED_SERVICE]));
    }

    private static function warning(ServiceLink $link): ?string
    {
        return match (true) {
            $link->isLive() => sprintf(
                'WHMCS service #%d was deleted, but its Sign.net portal %s (tenant %s) is still %s. Delete it in '
                . 'your Sign.net console, link it to another service, or import it under Addons > Sign.net Reseller > '
                . 'Portals.',
                $link->serviceId,
                $link->hostname,
                (string) $link->tenantId,
                $link->state,
            ),
            $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN => sprintf(
                'WHMCS service #%d was deleted, but Sign.net never answered the call that was to make its portal %s, '
                . 'so that portal may exist. Open Addons > Sign.net Reseller: the dashboard lists it if it does.',
                $link->serviceId,
                $link->hostname,
            ),
            default => null,
        };
    }
}
