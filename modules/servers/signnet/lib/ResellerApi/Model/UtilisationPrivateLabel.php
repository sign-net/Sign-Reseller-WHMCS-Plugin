<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * One private label's row of Utilisation, as quantities by item code.
 */
final class UtilisationPrivateLabel
{
    /**
     * @param array<string, int> $allocated What its package and add-ons give it now.
     * @param array<string, int> $used Documents and notarisations this cycle; seats and templates held now.
     * @param array<string, int> $carried What it has left from earlier cycles, for the items that carry over.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $primaryHost,
        public readonly array $allocated,
        public readonly array $used,
        public readonly array $carried,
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
            $payload->intMap('allocated'),
            $payload->intMap('used'),
            $payload->intMap('carried'),
        );
    }
}
