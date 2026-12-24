<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

/**
 * What the plugin does on finding that Sign.net has deleted a service's portal, which someone may do in the
 * Sign.net console. Sign.net never brings a deleted portal back, so the service's link says so from then on, and
 * nothing asks about that portal again.
 */
final class PortalDeletion
{
    /** What a command answers that needs the portal. */
    public const MESSAGE = 'This service\'s portal was deleted. Run Create to give the service a new one, or Terminate '
        . 'to end it.';

    public function __construct(private readonly ServiceRepository $links)
    {
    }

    /**
     * Records the deletion, once however many pages and commands find it.
     *
     * @return ServiceLink The link as it is now.
     */
    public function record(ServiceLink $link, int $clientId): ServiceLink
    {
        if ($this->links->saveDeletion($link)) {
            logActivity(sprintf(
                'Sign.net: portal %s (tenant %s) of service #%d was found already deleted in Sign.net.',
                $link->hostname,
                (string) $link->tenantId,
                $link->serviceId,
            ), $clientId);
        }

        return $link->withDeletedPortal();
    }
}
