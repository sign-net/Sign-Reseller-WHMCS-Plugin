<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Model\AllocationOutcome;
use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\Model\Warning;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Brings a portal's package and add-ons to the plan, reading what it holds now first, so running
 * it again after any failure picks up where it stopped. A portal Sign.net has only just created
 * with the plan's package holds nothing else yet, so attachAfterAssignment() skips that read.
 *
 * Over the allowance Sign.net writes nothing and asks for confirmation; the converger confirms
 * only when told to, and otherwise stops, reporting the shortfall. Sign.net has no call that swaps a
 * package, so the old one ends first, and a swap that would not fit is caught before that.
 */
final class PlanConverger
{
    /** The confirmations an allocation may send: the first, and one more when its figures went stale. */
    private const CONFIRMATIONS = 2;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly AddonCatalogue $addons,
    ) {
    }

    /**
     * @throws PlanException When the plan names an add-on Sign.net does not have, a package swap would
     *     be to an archived package, or a swap failed (the message says what was put back).
     * @throws ApiException
     */
    public function converge(string $tenantId, DesiredPlan $plan, bool $confirm): ConvergeResult
    {
        $codes = $this->codesById($plan->addonQuantities);
        $managed = [];
        foreach ($codes as $addonId => $code) {
            $managed[$addonId] = $plan->addonQuantities[$code];
        }
        $current = $this->client->getAssignment($tenantId);
        $diff = PlanDiff::between($current, $plan->packageId, $managed);
        $notes = $diff->warnings;
        // Only an add-on to be attached must still be on sale; one the portal keeps as it is may be archived.
        foreach ($diff->attach as $addonId => $quantity) {
            $this->addons->require($codes[$addonId], $quantity);
        }

        if ($diff->unassign && $current !== null) {
            $shortfalls = $this->endPackage($tenantId, $current, $plan->packageId, $diff->attach, $confirm);
            if ($shortfalls !== []) {
                return ConvergeResult::held($shortfalls, [
                    sprintf('The portal keeps %s until the change is approved.', $current->code),
                ]);
            }
        }
        if ($diff->assign) {
            $swappedFrom = $diff->unassign ? $current : null;
            try {
                $outcome = $this->assign($tenantId, $plan->packageId, $confirm);
            } catch (ApiException $exception) {
                $restored = $this->restore($tenantId, $swappedFrom);
                if ($restored === null) {
                    throw $exception;
                }
                throw new PlanException($restored . ' ' . ErrorText::describe($exception), 0, $exception);
            }
            if ($outcome->isConfirmationRequired()) {
                $restored = $this->restore($tenantId, $swappedFrom);

                return ConvergeResult::held($outcome->warnings, $restored === null ? $notes : [...$notes, $restored]);
            }
        }
        foreach ($diff->detach as $attachment) {
            $this->client->removeAddon($tenantId, $attachment->subscriptionAddonId);
        }

        return $this->attachAll($tenantId, $diff->attach, $confirm, $notes, $diff->detach);
    }

    /**
     * For a portal Sign.net has just created with the plan's package: attaches the add-ons ordered,
     * without reading the assignment, which holds no add-ons yet.
     *
     * @throws PlanException When the plan orders an add-on Sign.net does not have, or has archived.
     * @throws ApiException
     */
    public function attachAfterAssignment(
        string $tenantId,
        DesiredPlan $plan,
        bool $confirm,
    ): ConvergeResult {
        $ordered = array_filter($plan->addonQuantities, static fn (int $quantity): bool => $quantity > 0);

        return $this->attachAll($tenantId, $this->byAddonId($ordered), $confirm, []);
    }

    /**
     * @param array<array-key, int> $quantities Add-on code => quantity.
     *
     * @return array<string, string> Add-on id => its code as the plan names it.
     *
     * @throws PlanException When Sign.net has no such add-on.
     * @throws ApiException
     */
    private function codesById(array $quantities): array
    {
        $codes = [];
        foreach (array_keys($quantities) as $code) {
            $codes[$this->addons->require((string) $code, 0)->addonId] = (string) $code;
        }

        return $codes;
    }

    /**
     * @param array<array-key, int> $quantities Add-on code => quantity.
     *
     * @return array<string, int> Add-on id => quantity.
     *
     * @throws PlanException
     * @throws ApiException
     */
    private function byAddonId(array $quantities): array
    {
        $byId = [];
        foreach ($quantities as $code => $quantity) {
            $byId[$this->addons->require((string) $code, $quantity)->addonId] = $quantity;
        }

        return $byId;
    }

    /**
     * @param array<string, int> $quantities Add-on id => quantity.
     * @param list<string> $notes
     * @param list<AssignedAddon> $replaced Attachments just removed so that these could replace them.
     *
     * @throws PlanException When Sign.net refused a replacement (the message says what the portal kept).
     * @throws ApiException
     */
    private function attachAll(
        string $tenantId,
        array $quantities,
        bool $confirm,
        array $notes,
        array $replaced = [],
    ): ConvergeResult {
        foreach ($quantities as $addonId => $quantity) {
            try {
                $outcome = $this->attach($tenantId, $addonId, $quantity, $confirm);
            } catch (ApiException $exception) {
                $this->keepAfterRefusal($tenantId, self::unreplaced($replaced, $quantities), $exception);
            }
            if ($outcome->isConfirmationRequired()) {
                $unreplaced = self::unreplaced($replaced, $quantities);

                return ConvergeResult::held($outcome->warnings, [...$notes, ...$this->keep($tenantId, $unreplaced)]);
            }
            unset($quantities[$addonId]);
        }

        return ConvergeResult::done($notes);
    }

    /**
     * @param list<AssignedAddon> $replaced
     * @param array<string, int> $notAttached Add-on id => quantity, of those not attached yet.
     *
     * @return list<AssignedAddon>
     */
    private static function unreplaced(array $replaced, array $notAttached): array
    {
        return array_values(array_filter(
            $replaced,
            static fn (AssignedAddon $addon): bool => array_key_exists($addon->addonId, $notAttached),
        ));
    }

    /**
     * When Sign.net refuses an add-on's new quantity, the portal keeps the add-ons it held rather than
     * going without them until the next run: attaches again (confirming, since it held them a moment
     * ago) those not yet replaced.
     *
     * @param list<AssignedAddon> $addons
     *
     * @throws PlanException Saying what was refused and what the portal kept.
     * @throws ApiException When there was nothing to keep.
     */
    private function keepAfterRefusal(string $tenantId, array $addons, ApiException $refusal): never
    {
        if ($addons === []) {
            throw $refusal;
        }
        $failure = $this->reattach($tenantId, $addons);
        $kept = $failure === null
            ? sprintf('The portal keeps %s as it was.', self::listed($addons))
            : sprintf('The portal\'s add-ons were removed to change them, and %s', $failure);

        throw new PlanException(ErrorText::describe($refusal) . ' ' . $kept, 0, $refusal);
    }

    /**
     * While a change of quantity waits for approval, the portal keeps the add-ons it held, rather than
     * going without them: attaches again (confirming, since it held them a moment ago) those whose
     * replacement is held.
     *
     * @param list<AssignedAddon> $addons
     *
     * @return list<string> A note for the activity log, when there was anything to keep.
     */
    private function keep(string $tenantId, array $addons): array
    {
        if ($addons === []) {
            return [];
        }
        $failure = $this->reattach($tenantId, $addons);

        return [$failure === null
            ? sprintf('The portal keeps %s until the change is approved.', self::listed($addons))
            : sprintf('The change is held, and %s', $failure)];
    }

    /**
     * Ends the portal's package so that $packageId can take its place. The credit the portal carries ends with
     * it, so whatever would keep the new package from being assigned is looked for first, rather than costing
     * the portal that credit.
     *
     * @param array<string, int> $addons Add-on id => quantity, of those to attach after the new package.
     *
     * @return list<Warning> What the swap would take past the allowance while that is not to be confirmed; the
     *     portal then keeps its package.
     *
     * @throws PlanException When the new package is archived, or Sign.net has the reseller on no plan.
     * @throws ApiException
     */
    private function endPackage(
        string $tenantId,
        Assignment $current,
        string $packageId,
        array $addons,
        bool $confirm,
    ): array {
        $package = $this->client->getPackage($packageId);
        if (!$package->isActive) {
            throw new PlanException(sprintf('The package %s is archived in Sign.net.', $package->code));
        }
        $quota = $this->client->getQuota();
        AllowancePreCheck::requirePlan($quota);
        if (!$confirm) {
            $granted = [];
            foreach ($addons as $addonId => $quantity) {
                $granted[] = [$this->client->getAddon($addonId), $quantity];
            }
            $used = $quota->privateLabel($tenantId)->actual ?? [];
            $shortfalls = AllowancePreCheck::swapShortfalls($quota, $current->allocated, $used, $package, $granted);
            if ($shortfalls !== []) {
                return $shortfalls;
            }
        }
        $this->client->unassignPackage($tenantId);

        return [];
    }

    private function assign(string $tenantId, string $packageId, bool $confirm): AllocationOutcome
    {
        return self::confirming(
            fn (?string $key): AllocationOutcome => $this->client->assignPackage($tenantId, $packageId, $key),
            $confirm,
        );
    }

    private function attach(string $tenantId, string $addonId, int $quantity, bool $confirm): AllocationOutcome
    {
        return self::confirming(
            fn (?string $key): AllocationOutcome => $this->client->attachAddon($tenantId, $addonId, $quantity, $key),
            $confirm,
        );
    }

    /**
     * Sends an allocation, and when told to confirm, sends it again with each confirmation key Sign.net
     * hands back. A key goes stale when the allowance moves before it arrives, and Sign.net then asks
     * again with fresh figures and a new key, so one more confirmation is allowed for that.
     *
     * @param \Closure(?string): AllocationOutcome $send Given the confirmation key, or null for none.
     */
    private static function confirming(\Closure $send, bool $confirm): AllocationOutcome
    {
        $outcome = $send(null);
        for ($sent = 0; $confirm && $outcome->isConfirmationRequired() && $sent < self::CONFIRMATIONS; $sent++) {
            $outcome = $send($outcome->confirmationKey);
        }

        return $outcome;
    }

    /**
     * After a swap that could not finish, puts the old package and its add-ons back (confirming,
     * since the portal held them a moment ago), so the portal is left as it was.
     *
     * @return string|null A note for the activity log; null when there was no swap.
     */
    private function restore(string $tenantId, ?Assignment $previous): ?string
    {
        if ($previous === null) {
            return null;
        }
        try {
            $isPutBack = $this->assign($tenantId, $previous->packageId, true)->isDone();
        } catch (ApiException $exception) {
            return sprintf(
                'The new package could not be assigned, and putting %s back failed too: %s',
                $previous->code,
                ErrorText::describe($exception),
            );
        }
        if (!$isPutBack) {
            return sprintf('The new package could not be assigned, and Sign.net did not put %s back.', $previous->code);
        }
        if ($previous->addons === []) {
            return sprintf('The new package could not be assigned, so %s was put back.', $previous->code);
        }
        $failure = $this->reattach($tenantId, $previous->addons);

        return $failure === null
            ? sprintf('The new package could not be assigned, so %s was put back with its add-ons.', $previous->code)
            : sprintf('The new package could not be assigned, so %s was put back, but %s', $previous->code, $failure);
    }

    /**
     * Attaches again the add-ons the portal held before the swap ended them. A rate limit ends the
     * attempt, because Sign.net would refuse the rest as well.
     *
     * @param list<AssignedAddon> $addons
     *
     * @return string|null Which add-ons are still missing and why; null when every one is back.
     */
    private function reattach(string $tenantId, array $addons): ?string
    {
        $missing = [];
        $reason = null;
        foreach ($addons as $index => $addon) {
            try {
                $isBack = $this->attach($tenantId, $addon->addonId, $addon->quantity, true)->isDone();
            } catch (RateLimitedException $exception) {
                $notTried = array_slice($addons, $index);

                return self::stillMissing([...$missing, ...$notTried], $reason ?? ErrorText::describe($exception));
            } catch (ApiException $exception) {
                $isBack = false;
                $reason ??= ErrorText::describe($exception);
            }
            if (!$isBack) {
                $missing[] = $addon;
            }
        }

        return $missing === [] ? null : self::stillMissing($missing, $reason);
    }

    /**
     * @param list<AssignedAddon> $addons
     */
    private static function stillMissing(array $addons, ?string $reason): string
    {
        return sprintf('attaching %s to it again failed', self::listed($addons))
            . ($reason === null ? '.' : ': ' . $reason);
    }

    /**
     * "SEATS5 (x1), DOCS100 (x2)".
     *
     * @param list<AssignedAddon> $addons
     */
    private static function listed(array $addons): string
    {
        return implode(', ', array_map(
            static fn (AssignedAddon $addon): string => sprintf('%s (x%d)', $addon->code, $addon->quantity),
            $addons,
        ));
    }
}
