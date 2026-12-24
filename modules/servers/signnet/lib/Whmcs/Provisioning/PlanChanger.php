<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\NotFoundException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Carries out a change of a portal's plan that has been checked. What Sign.net still refuses, because
 * something changed meanwhile, is put back where it can be, and the answer says how the portal is left.
 */
final class PlanChanger
{
    private readonly Allocator $allocator;
    private readonly PlanRestorer $restorer;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly PatientCalls $calls,
    ) {
        $this->allocator = new Allocator($client, $calls);
        $this->restorer = new PlanRestorer($client, $this->allocator);
    }

    /**
     * Takes the steps. When an answer is lost, that call may have been carried out all the same, so what
     * the portal holds now says which steps are left, and those are taken once more.
     *
     * @throws PlanException When Sign.net refused part of the change, or stopped answering.
     * @throws ApiException
     */
    public function carryOut(PlanChange $change, PlanDiff $steps, OverAllowance $limit): ConvergeResult
    {
        try {
            return $this->take($change, $steps, $limit);
        } catch (TransportException | ServerException $exception) {
            return $this->finish($change, $limit, $exception);
        }
    }

    /**
     * @throws PlanException
     * @throws ApiException
     */
    private function finish(PlanChange $change, OverAllowance $limit, ApiException $lostAnswer): ConvergeResult
    {
        try {
            $now = $this->calls->make(fn (): ?Assignment => $this->client->getAssignment($change->tenantId));

            return $this->take($change, $change->from($now), $limit);
        } catch (TransportException | ServerException) {
            throw new PlanException(
                'Sign.net stopped answering while the portal\'s plan was being changed, so the portal may be '
                . 'without part of it. Once Sign.net answers again, run the command again. Details: '
                . ErrorText::describe($lostAnswer),
                0,
                $lostAnswer,
            );
        }
    }

    /**
     * @throws PlanException
     * @throws ApiException
     */
    private function take(PlanChange $change, PlanDiff $steps, OverAllowance $limit): ConvergeResult
    {
        if ($steps->unassign) {
            $this->end(fn () => $this->client->unassignPackage($change->tenantId));
        }
        $held = $steps->assign ? $this->assign($change, $limit) : null;
        if ($held !== null) {
            return $held;
        }
        foreach ($steps->detach as $addon) {
            $this->end(fn () => $this->client->removeAddon($change->tenantId, $addon->subscriptionAddonId));
        }

        return $this->attachAll($change, $steps->attach, $limit);
    }

    /**
     * Ends something the portal holds.
     *
     * @param \Closure(): void $end
     *
     * @throws ApiException
     */
    private function end(\Closure $end): void
    {
        try {
            $this->calls->make($end);
        } catch (NotFoundException) {
            // The portal no longer holds it, which is what was wanted.
        }
    }

    /**
     * @return ConvergeResult|null Null when the package was assigned; otherwise it is held, with the old
     *     package of a swap put back.
     *
     * @throws PlanException When Sign.net refused the new package of a swap.
     * @throws ApiException
     */
    private function assign(PlanChange $change, OverAllowance $limit): ?ConvergeResult
    {
        $swapped = $change->isSwap() ? $change->before : null;
        try {
            $shortfalls = $this->allocator->assign(
                $change->tenantId,
                $change->packageId,
                $change->heldBefore(),
                $limit,
            );
        } catch (ApiException $exception) {
            if ($swapped === null || !self::isRefusal($exception)) {
                throw $exception;
            }
            $restored = $this->restorer->putPackageBack($change->tenantId, $swapped);
            throw new PlanException($restored . ' ' . ErrorText::describe($exception), 0, $exception);
        }
        if ($shortfalls === []) {
            return null;
        }

        return ConvergeResult::held(
            $shortfalls,
            $swapped === null ? null : $this->restorer->putPackageBack($change->tenantId, $swapped),
        );
    }

    /**
     * @param array<string, int> $addons Add-on id => quantity.
     *
     * @throws PlanException When Sign.net refused an add-on.
     * @throws ApiException
     */
    private function attachAll(PlanChange $change, array $addons, OverAllowance $limit): ConvergeResult
    {
        foreach ($addons as $addonId => $quantity) {
            try {
                $shortfalls = $this->allocator->attach(
                    $change->tenantId,
                    $addonId,
                    $quantity,
                    $change->heldBefore(),
                    $limit,
                );
            } catch (ApiException $exception) {
                if (!self::isRefusal($exception)) {
                    throw $exception;
                }
                $left = $this->leaveWithout($change, $addons);
                throw new PlanException($left . ' ' . ErrorText::describe($exception), 0, $exception);
            }
            if ($shortfalls !== []) {
                return ConvergeResult::held($shortfalls, $this->leaveWithout($change, $addons));
            }
            unset($addons[$addonId]);
        }

        return ConvergeResult::done();
    }

    /**
     * Settles a portal whose add-ons $notAttached could not be attached: those it held before in another
     * quantity come back, unless they ended with its old package.
     *
     * @param array<string, int> $notAttached Add-on id => quantity.
     *
     * @return string How the portal is left, as a sentence.
     */
    private function leaveWithout(PlanChange $change, array $notAttached): string
    {
        $replaced = array_values(array_filter(
            $change->isSwap() ? [] : $change->before->addons ?? [],
            static fn (AssignedAddon $addon): bool => array_key_exists($addon->addonId, $notAttached),
        ));
        if ($replaced !== []) {
            return $this->restorer->putAddonsBack($change->tenantId, $replaced);
        }
        $missing = [];
        foreach ($notAttached as $addonId => $quantity) {
            $missing[] = sprintf('%s (x%d)', $change->addonCodes[$addonId], $quantity);
        }

        return sprintf(
            $change->isSwap() ? 'The portal is on its new package, but without %s.' : 'The portal is without %s.',
            implode(', ', $missing),
        );
    }

    /**
     * Whether Sign.net answered no, rather than its answer being lost or the portal being gone.
     */
    private static function isRefusal(ApiException $exception): bool
    {
        return !$exception instanceof TransportException
            && !$exception instanceof ServerException
            && !$exception instanceof PrivateLabelGoneException;
    }
}
