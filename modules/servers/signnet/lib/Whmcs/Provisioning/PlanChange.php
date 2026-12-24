<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\Assignment;

/**
 * One run's change of a portal's plan: what the portal held when the run began, and what it is to hold.
 */
final class PlanChange
{
    /**
     * @param string $tenantId The portal; '' while it is still to be made.
     * @param array<string, int> $addons Add-on id => quantity wanted, for every add-on WHMCS manages (0 = none).
     * @param array<string, string> $addonCodes Add-on id => its code as the product names it.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly ?Assignment $before,
        public readonly string $packageId,
        public readonly array $addons,
        public readonly array $addonCodes,
    ) {
    }

    /**
     * What is left to do for a portal that holds $now.
     */
    public function from(?Assignment $now): PlanDiff
    {
        return PlanDiff::between($now, $this->packageId, $this->addons);
    }

    /**
     * Whether the package the portal held ends, and every add-on with it.
     */
    public function isSwap(): bool
    {
        return $this->before !== null && $this->before->packageId !== $this->packageId;
    }

    /**
     * @return array<string, int> What the portal held when the run began, by item code.
     */
    public function heldBefore(): array
    {
        return $this->before->allocated ?? [];
    }
}
