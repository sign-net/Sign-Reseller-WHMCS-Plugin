<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard\Problems;

use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\TerminationGuard;

/**
 * Live portals that do not hold the package and add-ons their service sells. A change held over the allowance is
 * listed with the orders (OrderProblems).
 */
final class PlanProblems
{
    /**
     * @return list<AttentionItem>
     */
    public static function of(ServiceCase $case): array
    {
        if (!$case->link->isLive() || $case->isMissing() || $case->hasEnded()) {
            return [];
        }

        $problem = match ($case->link->packageState) {
            ServiceLink::PACKAGE_HELD => null,
            ServiceLink::PACKAGE_FAILED => self::notApplied($case),
            default => $case->isBilled() ? self::notWhatItSells($case) : null,
        };

        return $problem === null ? [] : [$problem];
    }

    private static function notApplied(ServiceCase $case): AttentionItem
    {
        $error = $case->link->lastError;
        $hasReason = $error !== null && !TerminationGuard::isRefusal($error);

        return $case->item('Package or add-ons not applied', [
            ...($hasReason ? [$error] : []),
            $case->status === 'Pending' ? 'Run Create again on the service.' : 'Run Apply plan on the service.',
        ]);
    }

    /**
     * The package Sign.net's list says the portal holds, when it is not its product's: someone changed it in the
     * Sign.net console, or the service's product was changed without running Change Package.
     */
    private static function notWhatItSells(ServiceCase $case): ?AttentionItem
    {
        $package = $case->portal()?->package;
        if ($package !== null) {
            return $case->soldPackageId === null || $package->packageId === $case->soldPackageId
                ? null
                : $case->item('Portal holds another package than its product sells', [sprintf(
                    'Sign.net lists it with %s (%s). Run Apply plan on the service to give it the package its '
                    . 'product sells, or change the service\'s product.',
                    $package->name,
                    $package->code,
                )]);
        }

        return match ($case->portal()?->hasPackage) {
            null => null,
            true => $case->item('Portal holds a package of another reseller account', [
                'The reseller account it was in before assigned that package, so the one its product sells cannot be '
                    . 'applied. Only Sign.net can end it: contact Sign.net support.',
            ]),
            false => $case->item('Portal holds no package', [
                'Its people cannot make templates until it has one, and what else they use comes straight from your '
                    . 'allowance. Run Apply plan on the service.',
            ]),
        };
    }
}
