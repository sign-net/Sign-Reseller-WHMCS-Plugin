<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

use SignNet\Whmcs\Provisioning\HostnameNormalizer;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * The WHMCS side of a service (tblhosting), as far as the plugin reads and writes it.
 */
final class WhmcsServices
{
    /** WHMCS's statuses for a service it has set up and goes on billing. */
    public const BILLED_STATUSES = ['Active', 'Suspended'];

    /** WHMCS's status for a service that is paid in full: the client keeps it, and WHMCS invoices it no more. */
    public const COMPLETED = 'Completed';

    /** WHMCS's statuses for a service its client can use. */
    public const USED_STATUSES = ['Active', self::COMPLETED];

    /** WHMCS's statuses for a service it has ended and no longer bills. */
    public const ENDED_STATUSES = ['Cancelled', 'Terminated', 'Fraud'];

    /** A tenant id as Sign.net issues it, and as the service's Username holds it. */
    public const TENANT_ID_PATTERN = '/^[0-9a-f]{32}$/D';

    /**
     * WHMCS's status for the service (Pending, Active, Suspended, Terminated, ...), or null when
     * the service no longer exists.
     */
    public static function status(int $serviceId): ?string
    {
        $status = Capsule::table('tblhosting')->where('id', $serviceId)->value('domainstatus');

        return $status === null ? null : (string) $status;
    }

    /**
     * The server the link's service is on now, which may have changed since its portal was made; null once WHMCS has
     * deleted that service, and perhaps given its id to a newer one.
     */
    public static function serverOf(ServiceLink $link): ?int
    {
        $service = Rows::first(Capsule::table('tblhosting')->where('id', $link->serviceId));

        return $service !== null && $link->isFor(ServiceIdentity::fromRow($service)) ? (int) $service['server'] : null;
    }

    /** Whether WHMCS still has the service the link was made for, and not a newer one with its id. */
    public static function has(ServiceLink $link): bool
    {
        $service = self::identity($link->serviceId);

        return $service !== null && $link->isFor($service);
    }

    /**
     * Whether the link keeps its portal from other services. It does while WHMCS may still bill its own service, and
     * while the service with its id has a button that unlinks the portal. Once the portal is recorded as deleted, it
     * does only while its own service could be linked to it again.
     * "Link existing portal" takes any other over, so the list of portals to import has to ask this too.
     */
    public static function holds(ServiceLink $link): bool
    {
        $service = Rows::first(
            Capsule::table('tblhosting')
                ->leftJoin('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
                ->where('tblhosting.id', $link->serviceId)
                ->select('tblhosting.orderid', 'tblhosting.regdate', 'tblhosting.username')
                ->addSelect('tblhosting.domainstatus', 'tblproducts.servertype'),
        );
        if ($service === null) {
            return false;
        }
        $mayBeBilled = $link->isFor(ServiceIdentity::fromRow($service))
            && !in_array($service['domainstatus'], self::ENDED_STATUSES, true);

        // Only products of this module have the buttons that link and unlink one.
        $hasButtons = $service['servertype'] === Version::MODULE;

        return $link->isLive() ? $mayBeBilled || $hasButtons : $mayBeBilled && $hasButtons;
    }

    /** Whether the service's product sells portals with this module. */
    public static function isPortals(int $serviceId): bool
    {
        return Capsule::table('tblhosting')
            ->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->where('tblhosting.id', $serviceId)
            ->where('tblproducts.servertype', Version::MODULE)
            ->exists();
    }

    /**
     * The reason WHMCS recorded for suspending the service, empty when it has none.
     */
    public static function suspendReason(int $serviceId): string
    {
        return (string) Capsule::table('tblhosting')->where('id', $serviceId)->value('suspendreason');
    }

    /**
     * What tells the service with this id from another that had it, or null when no service has it.
     */
    public static function identity(int $serviceId): ?ServiceIdentity
    {
        $service = Rows::first(
            Capsule::table('tblhosting')->where('id', $serviceId)->select('orderid', 'regdate', 'username'),
        );

        return $service === null ? null : ServiceIdentity::fromRow($service);
    }

    /** @return array<int, ProductSettings> The Module Settings of each Sign.net service's product, by service id. */
    public static function productSettings(): array
    {
        $services = Rows::all(
            Capsule::table('tblhosting')
                ->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
                ->where('tblproducts.servertype', Version::MODULE)
                ->select(['tblhosting.id', ...array_map(
                    static fn (string $option): string => 'tblproducts.' . $option,
                    array_keys((new ProductSettings(null))->toConfigOptions()),
                )]),
        );
        $settings = [];
        foreach ($services as $service) {
            $settings[(int) $service['id']] = ProductSettings::fromParams($service);
        }

        return $settings;
    }

    /** @return int The highest id a service has: the next one WHMCS makes gets a higher one. */
    public static function newestId(): int
    {
        return (int) Capsule::table('tblhosting')->max('id');
    }

    /** @return list<int> The client's services on the product that WHMCS made after the one with id $serviceId. */
    public static function madeAfter(int $serviceId, int $clientId, int $productId): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], Rows::all(
            Capsule::table('tblhosting')
                ->select('id')
                ->where('id', '>', $serviceId)
                ->where('userid', $clientId)
                ->where('packageid', $productId)
                ->orderBy('id'),
        ));
    }

    /**
     * Sets the date WHMCS invoices the service by, which its API neither shows nor sets.
     *
     * @param string $date YYYY-MM-DD.
     */
    public static function setNextInvoiceDate(int $serviceId, string $date): void
    {
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['nextinvoicedate' => $date]);
    }

    /**
     * Shows the portal on the service: its tenant id as the username and its hostname as the domain.
     * WHMCS prints both as stored, so they are written only in the form Sign.net gives them, which
     * holds no character HTML treats specially.
     *
     * @throws \UnexpectedValueException When either is not in that form; the service is left as it was.
     */
    public static function showPortal(ServiceLink $link): void
    {
        if (
            preg_match(self::TENANT_ID_PATTERN, (string) $link->tenantId) !== 1
            || !HostnameNormalizer::isValid($link->hostname)
        ) {
            throw new \UnexpectedValueException(
                'Sign.net gave this portal a tenant id or address that is not valid, so the service\'s Username '
                . 'and Domain were left as they were. Contact Sign.net.',
            );
        }
        Capsule::table('tblhosting')
            ->where('id', $link->serviceId)
            ->update(['username' => (string) $link->tenantId, 'domain' => $link->hostname]);
    }

    /**
     * Takes the tenant id of a portal the service no longer manages out of its Username, where it would
     * still name the portal to link. The Domain stays, so linking the portal again finds it.
     */
    public static function forgetPortal(ServiceLink $link): void
    {
        Capsule::table('tblhosting')
            ->where('id', $link->serviceId)
            ->where('username', (string) $link->tenantId)
            ->update(['username' => '']);
    }

    /**
     * Takes the portal's tenant id out of every other service's Username, by which WHMCS finds the service to bill for
     * what the portal used. An earlier version left it there when it unlinked a portal.
     */
    public static function forgetElsewhere(ServiceLink $link): void
    {
        // Read first, because MySQL locks every service that an update by Username looks at.
        $others = Rows::all(
            Capsule::table('tblhosting')
                ->select('id')
                ->where('username', $link->tenantId)
                ->where('id', '<>', $link->serviceId),
        );
        Capsule::table('tblhosting')
            ->whereIn('id', array_column($others, 'id'))
            ->where('username', $link->tenantId)
            ->update(['username' => '']);
    }
}
