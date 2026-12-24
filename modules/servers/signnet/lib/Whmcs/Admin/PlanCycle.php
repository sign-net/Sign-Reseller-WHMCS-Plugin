<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin;

use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\ResellerApi\Model\ItemCode;

/**
 * The billing cycle of the reseller's own Sign.net plan. Sign.net renews what a portal was given on that cycle,
 * whatever billing cycle the package or add-on it came from has.
 */
final class PlanCycle
{
    private function __construct(private readonly ?string $billingCycle)
    {
    }

    /** One call to Sign.net. The forms work without its answer, so a failed one only leaves the cycle unnamed. */
    public static function read(SignNetServer $server): self
    {
        try {
            return new self($server->pageClient()->getQuota()->plan?->billingCycle);
        } catch (\Exception) {
            return self::unknown();
        }
    }

    /** For a form that comes back after a failed save: another slow call could cost what was typed in it. */
    public static function unknown(): self
    {
        return new self(null);
    }

    /**
     * What the quantities on a form mean.
     *
     * @param string $what "package" or "add-on".
     */
    public function explanation(string $what): string
    {
        return sprintf(
            'Documents and notarisations are given %s, whatever billing cycle the %s has. Seats and templates are how '
                . 'many a portal may have at once.',
            match ($this->billingCycle) {
                null => 'for each cycle of your own Sign.net plan',
                BillingCycle::ONE_TIME => 'once and never renew, because your own Sign.net plan is billed once',
                default => 'for each cycle of your own Sign.net plan, which is billed '
                    . self::billed($this->billingCycle),
            },
            $what,
        );
    }

    /**
     * A warning about a package or an add-on that gives something Sign.net renews, and is billed on another cycle
     * than the reseller's plan; otherwise ''.
     *
     * @param string $what "package" or "add-on".
     * @param array<array-key, string> $quantities Item code => how many it gives, as typed.
     */
    public function mismatch(string $what, string $billingCycle, array $quantities): string
    {
        $renewed = (int) ($quantities[ItemCode::DOCUMENTS] ?? '') + (int) ($quantities[ItemCode::NOTARIZATIONS] ?? '');
        if ($renewed === 0 || $this->billingCycle === null || $this->billingCycle === $billingCycle) {
            return '';
        }

        return AdminHtml::alert('warning', sprintf(
            'This %1$s is billed %2$s, but your own Sign.net plan is billed %3$s. A portal gets the %1$s\'s documents '
                . 'and notarisations %4$s',
            $what,
            self::billed($billingCycle),
            self::billed($this->billingCycle),
            $this->billingCycle === BillingCycle::ONE_TIME
                ? 'once, and they never renew.'
                : 'once for each cycle of your plan, so set how many it should have for that whole cycle.',
        ));
    }

    private static function billed(string $billingCycle): string
    {
        return $billingCycle === BillingCycle::ONE_TIME ? 'once' : strtolower(CatalogueLabels::cycle($billingCycle));
    }
}
