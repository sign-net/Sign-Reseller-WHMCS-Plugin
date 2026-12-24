<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * The reseller's points and those of its live private labels, as they stand.
 */
final class Points
{
    /**
     * @param list<PointsPool> $privateLabels
     */
    public function __construct(
        public readonly PointsPool $reseller,
        public readonly array $privateLabels,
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
            $payload->decode('reseller', [PointsPool::class, 'fromArray']),
            $payload->decodeList('privateLabels', [PointsPool::class, 'fromArray']),
        );
    }
}
