<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

/**
 * The link saved under a service's id was made for a deleted service that had the same id, and
 * still manages that service's live portal.
 */
final class OrphanedLinkException extends \RuntimeException
{
    /**
     * @param ServiceIdentity $service The service that has the id now.
     */
    public function __construct(ServiceLink $link, ServiceIdentity $service)
    {
        parent::__construct(sprintf(
            'The Sign.net portal %1$s (tenant %2$s) was made for a WHMCS service since deleted, and WHMCS has given '
            . 'that service\'s id, #%3$d, to this newer service. Nothing was done to the portal. To give this '
            . 'service a portal of its own, click "Unlink (keeps the portal)", then run Create. To manage %1$s '
            . 'again, unlink it here, then use "Link existing portal" on the service it belongs to.%4$s',
            $link->hostname,
            (string) $link->tenantId,
            $link->serviceId,
            self::ifOnlyTheDateChanged($link, $service),
        ));
    }

    /**
     * What to add when only the registration date tells $service from the deleted one: an administrator may have
     * changed that date on the link's own service. Empty when $service came from another order.
     */
    public static function ifOnlyTheDateChanged(ServiceLink $link, ServiceIdentity $service): string
    {
        return $link->orderId !== $service->orderId ? '' : sprintf(
            ' If #%d is still the same service and only its registration date was changed, put the tenant id in its '
            . 'Username and save it instead.',
            $link->serviceId,
        );
    }
}
