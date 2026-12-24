<?php

declare(strict_types=1);

namespace WHMCS\UsageBilling\Contracts\Metrics;

interface UnitInterface
{
    /** @return string */
    public function name();

    /**
     * @param string|float|int $value
     *
     * @return string
     */
    public function perUnitName($value);
}
