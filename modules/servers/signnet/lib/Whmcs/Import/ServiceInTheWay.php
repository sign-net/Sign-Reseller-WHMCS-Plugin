<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

/**
 * A service that keeps a portal from being imported.
 */
final class ServiceInTheWay
{
    /**
     * @param string $why For the administrator, with what to do about it.
     * @param bool $isManager Whether it manages the portal and is billed for it, so that there is nothing to import.
     */
    public function __construct(
        public readonly int $serviceId,
        public readonly int $clientId,
        public readonly string $why,
        public readonly bool $isManager = false,
    ) {
    }
}
