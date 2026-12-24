<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Provisioning\PortalDeletion;

/**
 * The check every button makes that needs the service's portal.
 */
final class ManagedPortal
{
    /**
     * @throws PlanException When the link manages no portal.
     */
    public static function link(?ServiceLink $link): ServiceLink
    {
        if ($link === null || !$link->isLinked()) {
            throw new PlanException('This service has no Sign.net portal.');
        }
        if (!$link->isLive()) {
            throw new PlanException(PortalDeletion::MESSAGE);
        }

        return $link;
    }
}
