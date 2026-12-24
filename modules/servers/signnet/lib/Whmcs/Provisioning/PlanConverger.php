<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\Warning;
use SignNet\ResellerApi\ResellerClient;
use SignNet\ResellerApi\Support\Sleeper;
use SignNet\Whmcs\Support\ActivityLog;

/**
 * Brings a portal's package and add-ons to the plan, reading what it holds now first, so running
 * it again after any failure picks up where it stopped.
 *
 * Sign.net has no call that swaps a package, so the old one ends first, and with it the credit the
 * portal carries. Everything that could stop the whole change is therefore looked at before anything
 * is touched, and a change that goes past the allowance is held with the portal as it was.
 */
final class PlanConverger
{
    private readonly PlanChanger $changer;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly AddonCatalogue $addons,
        private readonly ActivityLog $activity,
        Sleeper $sleeper,
    ) {
        $this->changer = new PlanChanger($client, new PatientCalls($sleeper));
    }

    /**
     * Whether an order for a new portal can go ahead.
     *
     * @return list<Warning> What the order is held for: what it takes past the allowance, when the run may
     *     not go that far. None when it can go ahead.
     *
     * @throws PlanException When the package or an add-on cannot be sold now, or the reseller is on no plan.
     * @throws ApiException
     */
    public function checkOrder(DesiredPlan $plan, OverAllowance $limit): array
    {
        $order = $this->order('', $plan);

        return $this->heldFor($order, $order->from(null), $limit);
    }

    /**
     * Gives a portal Sign.net has just created the add-ons ordered, and the package too unless Sign.net
     * assigned it in the same call. The order was checked before, and the portal holds nothing else, so
     * neither is read again.
     *
     * @throws PlanException When Sign.net refused part of the plan (the message says what the portal lacks).
     * @throws ApiException
     */
    public function complete(
        string $tenantId,
        DesiredPlan $plan,
        bool $hasPackage,
        OverAllowance $limit,
    ): ConvergeResult {
        $order = $this->order($tenantId, $plan);

        return $this->changer->carryOut(
            $order,
            $hasPackage ? PlanDiff::attaching($order->addons) : $order->from(null),
            $limit,
        );
    }

    /**
     * Brings a portal that may hold a package already to the plan.
     *
     * @throws PlanException When the plan cannot be applied as it stands, or a change could not be finished
     *     (the message says how the portal was left).
     * @throws ApiException
     */
    public function converge(string $tenantId, DesiredPlan $plan, OverAllowance $limit): ConvergeResult
    {
        [$quantities, $codes] = $this->byAddonId($plan->addonQuantities);
        $before = $this->client->getAssignment($tenantId);
        $change = new PlanChange($tenantId, $before, $plan->packageId, $quantities, $codes);
        $steps = $change->from($before);
        // Only an add-on to be attached must still be on sale; one the portal keeps as it is may be archived.
        foreach ($steps->attach as $addonId => $quantity) {
            $this->addons->require($codes[$addonId], $quantity);
        }
        $shortfalls = $this->heldFor($change, $steps, $limit);
        if ($shortfalls !== []) {
            return ConvergeResult::held(
                $shortfalls,
                $before === null ? null : sprintf('The portal keeps %s as it is meanwhile.', $before->code),
            );
        }
        array_map($this->activity->note(...), $steps->warnings);

        return $this->changer->carryOut($change, $steps, $limit);
    }

    /**
     * The plan of a new portal, whose add-ons must all be on sale.
     *
     * @param string $tenantId '' while the portal is still to be made.
     *
     * @throws PlanException
     * @throws ApiException
     */
    private function order(string $tenantId, DesiredPlan $plan): PlanChange
    {
        $ordered = array_filter($plan->addonQuantities, static fn (int $quantity): bool => $quantity > 0);
        [$quantities, $codes] = $this->byAddonId($ordered, true);

        return new PlanChange($tenantId, null, $plan->packageId, $quantities, $codes);
    }

    /**
     * @param array<array-key, int> $addonQuantities Add-on code => quantity.
     * @param bool $onSale Whether an add-on of which some are wanted must still be on sale.
     *
     * @return array{array<string, int>, array<string, string>} Add-on id => quantity, and add-on id => code.
     *
     * @throws PlanException When Sign.net has no such add-on, or has archived one that must be on sale.
     * @throws ApiException
     */
    private function byAddonId(array $addonQuantities, bool $onSale = false): array
    {
        $quantities = [];
        $codes = [];
        foreach ($addonQuantities as $code => $quantity) {
            $addonId = $this->addons->require((string) $code, $onSale ? $quantity : 0)->addonId;
            $quantities[$addonId] = $quantity;
            $codes[$addonId] = (string) $code;
        }

        return [$quantities, $codes];
    }

    /**
     * What the change takes past the allowance, when the run may not go that far; none when it may, and the
     * activity log then keeps what it confirmed.
     *
     * @return list<Warning>
     *
     * @throws PlanException
     * @throws ApiException
     */
    private function heldFor(PlanChange $change, PlanDiff $steps, OverAllowance $limit): array
    {
        $shortfalls = $steps->allocates() ? $this->shortfalls($change, $steps) : [];
        if (!$limit->covers($shortfalls)) {
            return $shortfalls;
        }
        if ($shortfalls !== []) {
            $this->activity->note('Confirmed past your Sign.net allowance: ' . Allowance::describe($shortfalls));
        }

        return [];
    }

    /**
     * What the whole plan would take past the allowance: the package together with every add-on the portal
     * will hold, those WHMCS does not manage included.
     *
     * @return list<Warning>
     *
     * @throws PlanException When the new package is archived, or Sign.net has the reseller on no plan.
     * @throws ApiException
     */
    private function shortfalls(PlanChange $change, PlanDiff $steps): array
    {
        $held = $change->heldBefore();
        $allowance = new Allowance($this->client->getQuota(), $change->tenantId, $held);
        $planned = $held;
        if ($steps->assign) {
            $package = $this->client->getPackage($change->packageId);
            if (!$package->isActive) {
                throw new PlanException(sprintf('The package %s is archived in Sign.net.', $package->code));
            }
            $planned = Quantities::ofPackage($package);
        }
        foreach ($steps->detach as $addon) {
            $planned = Quantities::subtract($planned, $this->addons->granted($addon->addonId, $addon->quantity));
        }
        foreach ($steps->attach as $addonId => $quantity) {
            $planned = Quantities::add($planned, $this->addons->granted($addonId, $quantity));
        }

        return $allowance->shortfalls($planned, $held);
    }
}
