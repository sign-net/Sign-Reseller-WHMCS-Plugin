<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use WHMCS\Database\Capsule;

/**
 * Whether Terminate may delete a service's portal. Deleting cannot be undone, and an address whose domain was
 * connected can never be used again, so every Terminate follows the product's setting, whoever runs it: WHMCS
 * does not say whether an administrator's Terminate is one they chose or one of a queue of failed ones they
 * retried. "Allow deletion" on the service page is how they say they mean this portal.
 */
final class TerminationGuard
{
    private const ALLOWED_SECONDS = 3600;
    private const REFUSED = 'Not deleted: ';

    /**
     * Why the portal may not be deleted now, or null when it may.
     */
    public static function refusal(ServiceLink $link, ProductSettings $product): ?string
    {
        if (self::secondsAllowed($link) > 0) {
            return null;
        }

        return match ($product->termination) {
            ProductSettings::TERMINATE_ALWAYS => null,
            ProductSettings::TERMINATE_NEVER => self::REFUSED . 'deleting a portal is permanent, and this product '
                . 'never does it on its own. To delete the portal, click "Allow deletion", then run Terminate within '
                . 'an hour.',
            default => self::hasCancellationRequest($link) ? null : self::REFUSED . 'deleting a portal is '
                . 'permanent, and this product does it only after the client asks to cancel. This service has no '
                . 'cancellation request' . self::sinceItsLastPortal($link) . '. To delete the portal anyway, click '
                . '"Allow deletion", then run Terminate within an hour.',
        };
    }

    /**
     * What to say while an administrator's "Allow deletion" holds, in place of a refusal saved before they clicked
     * it. Null when it does not hold.
     */
    public static function allowance(ServiceLink $link): ?string
    {
        $seconds = self::secondsAllowed($link);

        return $seconds === 0 ? null : sprintf(
            'Deletion is allowed for another %d min. Run Terminate to delete the portal.',
            (int) ceil($seconds / 60),
        );
    }

    public static function isRefusal(?string $message): bool
    {
        return $message !== null && str_starts_with($message, self::REFUSED);
    }

    private static function secondsAllowed(ServiceLink $link): int
    {
        return max(0, (int) $link->deletionAllowedAt + self::ALLOWED_SECONDS - time());
    }

    /**
     * Whether the client asked to cancel this service and its portal. A request from before the service was registered
     * is that of a deleted service, whose id WHMCS gave this one. One from no later than the day the service lost a
     * portal was about that one: WHMCS keeps a request it has acted on.
     */
    private static function hasCancellationRequest(ServiceLink $link): bool
    {
        $requests = Capsule::table('tblcancelrequests')->where('relid', $link->serviceId);
        $registeredOn = WhmcsServices::identity($link->serviceId)?->registeredOn;
        if ($registeredOn !== null) {
            $requests->where('date', '>=', $registeredOn);
        }
        if ($link->portalDeletedAt !== null) {
            $requests->where('date', '>', date('Y-m-d 23:59:59', $link->portalDeletedAt));
        }

        return $requests->exists();
    }

    private static function sinceItsLastPortal(ServiceLink $link): string
    {
        return $link->portalDeletedAt === null ? '' : sprintf(
            ' made after %s, when its last portal was deleted',
            date('Y-m-d', $link->portalDeletedAt),
        );
    }
}
