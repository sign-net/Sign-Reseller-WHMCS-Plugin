<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * When each of a portal's logos was last uploaded, in milliseconds. Null when Sign.net has no record of an upload: a
 * new portal starts with Sign.net's own logos.
 */
final class LogoUploads
{
    public function __construct(public readonly ?int $headerAt, public readonly ?int $signInAt)
    {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a field is mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);

        return new self($payload->intOrNull('logoUploadedAt'), $payload->intOrNull('loginLogoUploadedAt'));
    }

    public function hasAny(): bool
    {
        return $this->headerAt !== null || $this->signInAt !== null;
    }
}
