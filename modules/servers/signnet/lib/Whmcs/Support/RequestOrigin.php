<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * Where WHMCS runs a module command from.
 */
final class RequestOrigin
{
    private const SERVICE_PAGE = 'clientsservices.php';

    public function __construct(
        private readonly bool $isAdminArea,
        private readonly string $sapi,
        private readonly string $script,
    ) {
    }

    public static function ofThisRequest(): self
    {
        return new self(defined('ADMINAREA'), PHP_SAPI, (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    }

    /**
     * Whether an administrator ran the command from the service's own page, which is how they show that they mean
     * this service. Anything else may be WHMCS's automation: the cron, a payment, even one an administrator
     * recorded, or the module queue, whose Retry All runs every failed command from the admin area too.
     */
    public function isServicePage(): bool
    {
        return $this->isAdminArea && $this->sapi !== 'cli' && basename($this->script) === self::SERVICE_PAGE;
    }
}
