<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

/**
 * What the administrator chose for one portal.
 */
final class ImportOrder
{
    /**
     * @param int $serverId The WHMCS server whose Sign.net account the portal is in.
     * @param string|null $nextDueDate YYYY-MM-DD; null on a free product, which is never due.
     * @param string $paymentMethod Its system name.
     * @param bool $makesOwner Whether the client may be made the owner of a portal nobody is on.
     */
    public function __construct(
        public readonly int $serverId,
        public readonly string $tenantId,
        public readonly WhmcsClient $client,
        public readonly ProductOffer $offer,
        public readonly ?string $nextDueDate,
        public readonly string $paymentMethod,
        public readonly bool $makesOwner = false,
    ) {
    }
}
