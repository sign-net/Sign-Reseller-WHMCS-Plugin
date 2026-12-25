<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

/**
 * How WHMCS bills a service, as its own API reads.
 */
final class ServiceTerms
{
    /**
     * @param string $cycle As WHMCS names it on a service: Monthly, for instance.
     * @param string $amount The recurring amount, without its currency.
     * @param string $nextDueDate YYYY-MM-DD.
     */
    public function __construct(
        public readonly string $status,
        public readonly string $cycle,
        public readonly string $amount,
        public readonly string $nextDueDate,
    ) {
    }

    public function areThoseOf(ImportOrder $order): bool
    {
        return $this->status === 'Active'
            && strcasecmp($this->cycle, $order->offer->cycleName()) === 0
            && ($order->nextDueDate === null || $this->nextDueDate === $order->nextDueDate);
    }
}
