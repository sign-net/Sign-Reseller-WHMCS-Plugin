<?php

declare(strict_types=1);

namespace WHMCS\UsageBilling\Metrics\Units;

use WHMCS\UsageBilling\Contracts\Metrics\UnitInterface;

/**
 * WHMCS declares the unit's name before the names it prints beside one and beside several.
 */
class WholeNumber implements UnitInterface
{
    public function __construct(
        private readonly string $name,
        private readonly ?string $singlePerUnitName = null,
        private readonly ?string $pluralPerUnitName = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    /** @param string|float|int $value */
    public function perUnitName($value): string
    {
        return (string) ((float) $value === 1.0 ? $this->singlePerUnitName : $this->pluralPerUnitName);
    }
}
