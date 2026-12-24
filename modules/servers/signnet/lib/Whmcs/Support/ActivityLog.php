<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * Writes what happened to one service into WHMCS's activity log, under its client.
 */
final class ActivityLog
{
    public function __construct(
        private readonly int $serviceId,
        private readonly int $clientId,
    ) {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public static function ofService(array $params): self
    {
        return new self((int) $params['serviceid'], (int) ($params['userid'] ?? 0));
    }

    public function note(string $message): void
    {
        logActivity(sprintf('Sign.net: %s (service #%d)', $message, $this->serviceId), $this->clientId);
    }
}
