<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * The points of the reseller, or of one private label. A private label without a package has no pool of its own and
 * spends from the reseller's.
 */
final class PointsPool
{
    /**
     * @param list<PointsBucket> $buckets One per item the pool holds.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $primaryHost,
        public readonly bool $hasPool,
        public readonly array $buckets,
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
            $payload->bool('hasPool'),
            $payload->decodeList('buckets', [PointsBucket::class, 'fromArray']),
        );
    }
}
