<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Catalogue;

/**
 * An add-on's configurable option as it stands in WHMCS.
 */
final class AddonOption
{
    /**
     * @param int $unitId The id WHMCS keeps the option's price under, and a service's quantity with.
     * @param string $groupName Plain text, decoded from WHMCS's HTML-encoded copy.
     * @param int $maxQuantity The most units one order can take; WHMCS reads 0 as no limit.
     * @param list<int> $linkedProductIds The products whose orders offer it, unless it is hidden.
     * @param list<string> $unpricedCurrencies The codes of the WHMCS currencies it has no price in, or one of 0.00.
     */
    public function __construct(
        public readonly int $optionId,
        public readonly int $unitId,
        public readonly int $groupId,
        public readonly string $groupName,
        public readonly int $maxQuantity,
        public readonly array $linkedProductIds,
        public readonly bool $isHidden,
        public readonly array $unpricedCurrencies,
    ) {
    }
}
