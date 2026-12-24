<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

/**
 * Another command on the service is still running, so this one did nothing.
 */
final class ServiceBusyException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another command on this service is still running. Try again in a minute.');
    }
}
