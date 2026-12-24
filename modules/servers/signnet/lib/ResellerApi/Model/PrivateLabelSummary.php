<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * A row of the reseller's private labels.
 */
final class PrivateLabelSummary
{
    /**
     * @param string $status A TenantStatus value.
     * @param string|null $appName The portal's name; null when Sign.net's answer leaves it out.
     * @param string|null $customDomain A second hostname the portal opens at; null when it has none.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $primaryHost,
        public readonly string $status,
        public readonly ?string $appName = null,
        public readonly ?string $customDomain = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);

        return new self(
            $payload->string('tenantId'),
            $payload->string('primaryHost'),
            $payload->string('status'),
            $payload->stringOrNull('appName'),
            $payload->stringOrNull('customDomain'),
        );
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::SUSPENDED;
    }
}
