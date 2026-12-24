<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\AllocationOutcome;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\Warning;
use SignNet\ResellerApi\ResellerClient;

/**
 * Gives a portal a package or an add-on. Sign.net writes nothing and asks for confirmation when it finds
 * that does not fit the allowance; the question is answered yes when it does fit after all (Allowance), or
 * when the run may go that far past it.
 */
final class Allocator
{
    /** A confirmation goes stale when the allowance moves before it arrives, and Sign.net asks again. */
    private const TRIES = 3;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly PatientCalls $calls,
    ) {
    }

    /**
     * @param array<string, int> $before What the portal held before the change began, by item code.
     *
     * @return list<Warning> What would go past the allowance, nothing having been allocated; none when it is done.
     *
     * @throws ApiException
     */
    public function assign(string $tenantId, string $packageId, array $before, OverAllowance $limit): array
    {
        return $this->allocate(
            fn (?string $key): AllocationOutcome => $this->client->assignPackage($tenantId, $packageId, $key),
            $tenantId,
            $before,
            $limit,
        );
    }

    /**
     * @param array<string, int> $before What the portal held before the change began, by item code.
     *
     * @return list<Warning> What would go past the allowance, nothing having been allocated; none when it is done.
     *
     * @throws ApiException
     */
    public function attach(
        string $tenantId,
        string $addonId,
        int $quantity,
        array $before,
        OverAllowance $limit,
    ): array {
        return $this->allocate(
            fn (?string $key): AllocationOutcome => $this->client->attachAddon($tenantId, $addonId, $quantity, $key),
            $tenantId,
            $before,
            $limit,
        );
    }

    /**
     * @param \Closure(?string): AllocationOutcome $send Given the confirmation key, or null for none.
     * @param array<string, int> $before
     *
     * @return list<Warning>
     *
     * @throws ApiException
     */
    private function allocate(\Closure $send, string $tenantId, array $before, OverAllowance $limit): array
    {
        $key = null;
        for ($try = 1;; $try++) {
            $outcome = $this->calls->make(static fn (): AllocationOutcome => $send($key));
            if (!$outcome->isConfirmationRequired()) {
                return [];
            }
            if ($try === self::TRIES) {
                return $outcome->warnings;
            }
            $shortfalls = $limit->isUnlimited()
                ? []
                : $this->shortfalls($tenantId, $outcome->warnings, $before);
            if (!$limit->covers($shortfalls)) {
                return $shortfalls;
            }
            $key = $outcome->confirmationKey;
        }
    }

    /**
     * @param list<Warning> $asked What Sign.net asked to confirm.
     * @param array<string, int> $before
     *
     * @return list<Warning> What of that really goes past the allowance as it stands now.
     *
     * @throws ApiException
     */
    private function shortfalls(string $tenantId, array $asked, array $before): array
    {
        $held = $this->calls->make(fn (): array => $this->client->getAssignment($tenantId)->allocated ?? []);
        $planned = [];
        foreach ($asked as $warning) {
            $planned[$warning->itemCode] = ($held[$warning->itemCode] ?? 0) + $warning->requested;
        }

        return (new Allowance($this->calls->make(fn (): Quota => $this->client->getQuota()), $tenantId, $held))
            ->shortfalls($planned, $before);
    }
}
