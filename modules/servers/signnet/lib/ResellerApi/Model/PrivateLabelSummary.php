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
     * @param AssignedPackage|null $package The reseller's package it holds.
     * @param bool|null $hasPackage Whether it holds a package at all, which without $package is one another
     *     reseller assigned before the private label moved here; null when the answer does not say.
     * @param int|null $createdAt In milliseconds since the Unix epoch; null when the answer does not say.
     * @param bool|null $isHostVerified Whether Sign.net has ever recorded the DNS of $primaryHost as correct; null
     *     when the answer does not say. It records that only when something makes it read that DNS, such as
     *     getPrivateLabel(), so a host that works can still read false.
     * @param string|null $appName The portal's name; null when Sign.net's answer leaves it out.
     * @param string|null $customDomain A second hostname the portal opens at; null when it has none.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $primaryHost,
        public readonly string $status,
        public readonly ?AssignedPackage $package = null,
        public readonly ?bool $hasPackage = null,
        public readonly ?int $createdAt = null,
        public readonly ?bool $isHostVerified = null,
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
        $package = $payload->decodeOrNull('assignedPackage', [AssignedPackage::class, 'fromArray']);

        return new self(
            $payload->string('tenantId'),
            $payload->string('primaryHost'),
            $payload->string('status'),
            $package,
            $package !== null ? true : $payload->boolOrNull('assignedByAnotherReseller'),
            $payload->intOrNull('createdAt'),
            $payload->has('hostVerifiedAt') ? $payload->intOrNull('hostVerifiedAt') !== null : null,
            $payload->stringOrNull('appName'),
            $payload->stringOrNull('customDomain'),
        );
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::SUSPENDED;
    }
}
