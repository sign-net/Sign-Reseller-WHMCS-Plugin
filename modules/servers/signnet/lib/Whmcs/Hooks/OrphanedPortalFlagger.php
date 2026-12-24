<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

/**
 * Keeps the link of a WHMCS service that is deleted (ServiceDelete) as the deleted service's, so no newer
 * service WHMCS gives the same id takes it for its own. Warns while the portal is still live, since nothing
 * would bill or terminate it any more, and the dashboard lists it.
 */
final class OrphanedPortalFlagger
{
    /**
     * @param array<string, mixed> $vars ServiceDelete's parameters: serviceid and userid.
     */
    public function flag(array $vars): void
    {
        // A service can be deleted before any module call or addon page has upgraded the tables,
        // and the save below writes every column.
        Schema::ensure();
        $services = new ServiceRepository();
        $serviceId = $vars['serviceid'] ?? null;
        $link = is_numeric($serviceId) ? $services->find((int) $serviceId) : null;
        if ($link === null) {
            return;
        }
        $link = $link->with(['orderId' => ServiceLink::ORDER_OF_DELETED_SERVICE]);
        if ($link->isLive()) {
            $warning = sprintf(
                'WHMCS service #%d was deleted, but its Sign.net portal %s (tenant %s) is still %s. Terminate it in '
                . 'Sign.net, or link it to another service.',
                $link->serviceId,
                $link->hostname,
                (string) $link->tenantId,
                $link->state,
            );
            $clientId = $vars['userid'] ?? null;
            logActivity('Sign.net: ' . $warning, is_numeric($clientId) ? (int) $clientId : 0);
            $link = $link->with(['lastError' => $warning]);
        }
        $services->save($link);
    }
}
