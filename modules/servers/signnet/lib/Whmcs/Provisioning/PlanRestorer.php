<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Puts back what a portal held when a change of its plan could not be finished. The portal held it a
 * moment ago, so Sign.net's question about the allowance is always answered yes.
 */
final class PlanRestorer
{
    public function __construct(
        private readonly ResellerClient $client,
        private readonly Allocator $allocator,
    ) {
    }

    /**
     * Puts back the package a swap ended, and its add-ons.
     *
     * @return string How the portal was left, as a sentence.
     */
    public function putPackageBack(string $tenantId, Assignment $before): string
    {
        $failure = null;
        try {
            $asked = $this->allocator->assign($tenantId, $before->packageId, [], OverAllowance::any());
            $failure = $asked === [] ? null : 'Sign.net kept asking to confirm it.';
        } catch (ApiException $exception) {
            $failure = self::reason($exception);
        }
        if ($failure !== null) {
            return sprintf(
                'The new package could not be assigned, and putting %s back failed too, so the portal %s: %s',
                $before->code,
                $this->holding($tenantId),
                $failure,
            );
        }
        $failure = $this->attachAgain($tenantId, $before->addons);

        return sprintf('The new package could not be assigned, so %s was put back', $before->code) . match (true) {
            $failure !== null => ', but ' . $failure,
            $before->addons === [] => '.' . $this->differences($tenantId, $before),
            default => ' with its add-ons.' . $this->differences($tenantId, $before),
        };
    }

    /**
     * Attaches add-ons again that were taken off to change their quantity.
     *
     * @param list<AssignedAddon> $addons
     *
     * @return string What the portal holds of them now, as a sentence.
     */
    public function putAddonsBack(string $tenantId, array $addons): string
    {
        $failure = $this->attachAgain($tenantId, $addons);

        return $failure === null
            ? sprintf('The portal keeps %s as it was.', self::listed($addons))
            : sprintf('The portal\'s add-ons were removed to change them, and %s', $failure);
    }

    /**
     * Attaches every add-on it can. A rate limit ends the attempt, because Sign.net would refuse the rest too.
     *
     * @param list<AssignedAddon> $addons
     *
     * @return string|null Which are still missing and why; null when every one is back.
     */
    private function attachAgain(string $tenantId, array $addons): ?string
    {
        $missing = [];
        $reason = null;
        foreach ($addons as $index => $addon) {
            try {
                $isBack = $this->attach($tenantId, $addon);
            } catch (ApiException $exception) {
                $isBack = false;
                $reason ??= self::reason($exception);
                if ($exception instanceof RateLimitedException) {
                    array_push($missing, ...array_slice($addons, $index));
                    break;
                }
            }
            if (!$isBack) {
                $missing[] = $addon;
            }
        }

        return $missing === [] ? null : sprintf(
            'attaching %s to it again failed%s',
            self::listed($missing),
            $reason === null ? '.' : ': ' . $reason,
        );
    }

    /**
     * @throws ApiException
     */
    private function attach(string $tenantId, AssignedAddon $addon): bool
    {
        return $this->allocator->attach($tenantId, $addon->addonId, $addon->quantity, [], OverAllowance::any()) === [];
    }

    /**
     * "holds no package", as far as Sign.net can say.
     */
    private function holding(string $tenantId): string
    {
        try {
            $now = $this->client->getAssignment($tenantId);
        } catch (ApiException) {
            return 'may hold no package';
        }

        return $now === null ? 'holds no package' : sprintf('holds %s', $now->code);
    }

    /**
     * A package put back gives the quantities it has in Sign.net now, not those the portal was given when it
     * got it.
     *
     * @return string A sentence naming what differs, after a space; '' when nothing does or it cannot be read.
     */
    private function differences(string $tenantId, Assignment $before): string
    {
        try {
            $now = $this->client->getAssignment($tenantId)->allocated ?? [];
        } catch (ApiException) {
            return '';
        }
        $changed = [];
        foreach ($before->allocated as $itemCode => $quantity) {
            if (($now[$itemCode] ?? 0) !== $quantity) {
                $changed[] = sprintf('%s: %d, not %d', $itemCode, $now[$itemCode] ?? 0, $quantity);
            }
        }

        return $changed === [] ? '' : sprintf(
            ' It gives what the package gives today, which is not what the portal had (%s).',
            implode('; ', $changed),
        );
    }

    private static function reason(ApiException $exception): string
    {
        return match ($exception->errorCode) {
            ErrorCode::PACKAGE_INACTIVE => 'the package is archived in Sign.net.',
            ErrorCode::ADDON_INACTIVE => 'the add-on is archived in Sign.net.',
            default => ErrorText::describe($exception),
        };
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
