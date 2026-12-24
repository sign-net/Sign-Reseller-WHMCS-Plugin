<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\NamedLock;

/**
 * Lets one command at a time make, change or delete a service's portal, whichever of WHMCS's processes runs it.
 */
final class ServiceLock
{
    private const WAIT_SECONDS = 5;

    /**
     * @param \Closure(): string $work
     *
     * @return string What $work answers, or that another command is still running.
     */
    public static function run(int $serviceId, \Closure $work): string
    {
        return NamedLock::run('provision:' . $serviceId, self::WAIT_SECONDS, $work)
            ?? 'Another provisioning run for this service is still going. Try again in a minute.';
    }
}
