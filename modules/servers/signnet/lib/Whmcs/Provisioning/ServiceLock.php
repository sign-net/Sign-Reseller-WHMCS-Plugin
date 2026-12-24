<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\NamedLock;

/**
 * Runs the commands on one service one after the other, whichever of WHMCS's requests they come from.
 */
final class ServiceLock
{
    private const WAIT_SECONDS = 5;

    /**
     * @template T of object|string
     *
     * @param \Closure(): T $work Reads the service's link itself: a command that had to wait works from what the
     *     one before it saved.
     *
     * @return T
     *
     * @throws \Throwable What the work throws, or a ServiceBusyException when another command is still running.
     */
    public static function run(int $serviceId, \Closure $work): mixed
    {
        return NamedLock::run('provision:' . $serviceId, self::WAIT_SECONDS, $work)
            ?? throw new ServiceBusyException();
    }
}
