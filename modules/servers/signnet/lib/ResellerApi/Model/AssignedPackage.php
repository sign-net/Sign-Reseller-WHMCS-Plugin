<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * The reseller's package a private label holds, as the reseller's list of private labels names it.
 */
final class AssignedPackage
{
    public function __construct(
        public readonly string $packageId,
        public readonly string $code,
        public readonly string $name,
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

        return new self($payload->string('packageId'), $payload->string('code'), $payload->string('name'));
    }
}
