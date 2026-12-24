<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * Where a reseller's new portal owners are told to ask for help.
 */
final class SupportContact
{
    /**
     * @param string|null $url An https page.
     */
    public function __construct(public readonly ?string $email, public readonly ?string $url)
    {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);

        return new self($payload->stringOrNull('supportEmail'), $payload->stringOrNull('supportUrl'));
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return ['supportEmail' => $this->email, 'supportUrl' => $this->url];
    }
}
