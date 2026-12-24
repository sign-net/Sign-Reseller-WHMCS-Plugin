<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\Warning;

/**
 * How far a portal got towards its plan.
 */
final class ConvergeResult
{
    /**
     * @param list<Warning> $shortfalls Why it is held: what the plan would take past the allowance.
     * @param string|null $meanwhile What the portal holds until the change is approved, for the administrator.
     */
    private function __construct(
        public readonly bool $isDone,
        public readonly array $shortfalls = [],
        public readonly ?string $meanwhile = null,
    ) {
    }

    public static function done(): self
    {
        return new self(true);
    }

    /**
     * @param list<Warning> $shortfalls
     */
    public static function held(array $shortfalls, ?string $meanwhile = null): self
    {
        return new self(false, $shortfalls, $meanwhile);
    }
}
