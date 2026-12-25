<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\ResellerApi\Model\AssignedAddon;

/**
 * The service a portal was imported as.
 */
final class ImportedService
{
    /**
     * @param string $hostname The portal's address.
     * @param ServiceTerms|null $terms How it reads in WHMCS now; null when WHMCS did not say.
     * @param bool $portalHoldsWhatItSells Whether "Apply plan" has nothing to do.
     * @param list<AssignedAddon> $unbilledAddons Those the portal holds that WHMCS bills nothing for.
     * @param string $ownerEmail The address the portal's owner signs in with now; empty when it has none.
     * @param bool $madeOwner Whether the client was made that owner.
     */
    public function __construct(
        public readonly int $serviceId,
        public readonly int $orderId,
        public readonly string $hostname,
        public readonly ?ServiceTerms $terms,
        public readonly bool $portalHoldsWhatItSells,
        public readonly array $unbilledAddons,
        public readonly string $ownerEmail,
        public readonly bool $madeOwner,
    ) {
    }
}
