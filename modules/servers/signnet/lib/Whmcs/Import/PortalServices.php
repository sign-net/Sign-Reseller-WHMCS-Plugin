<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use Illuminate\Database\Query\Builder;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Support\ClientName;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * Finds the WHMCS service a portal has already, or that was meant for it. A second one would bill the portal twice.
 */
final class PortalServices
{
    /** Read once for a whole list. */
    private ?OrderedAddresses $addresses = null;

    public function __construct(private readonly ServiceRepository $links)
    {
    }

    /**
     * @return ServiceInTheWay|null Null when nothing keeps the portal from being imported. That includes a portal its
     *     service does not hold any more, as when WHMCS has deleted that service: it can be linked to a new one.
     */
    public function inTheWayOf(PrivateLabelSummary|PrivateLabel $portal): ?ServiceInTheWay
    {
        $link = $this->links->findByTenant($portal->tenantId);
        $holder = $link !== null && WhmcsServices::holds($link)
            ? Rows::first(self::services()->where('tblhosting.id', $link->serviceId))
            : null;
        if ($link !== null && $holder !== null) {
            return self::heldBy($holder, $link, $portal->tenantId);
        }
        $service = $this->naming($portal);

        return $service === null ? null : self::found($service, $this->whyItIsInTheWay($service, $portal));
    }

    /**
     * @param array<string, mixed> $service One that names the portal but does not manage it.
     */
    private function whyItIsInTheWay(array $service, PrivateLabelSummary|PrivateLabel $portal): string
    {
        $link = $this->links->find((int) $service['id']);
        if ($link !== null && !WhmcsServices::has($link)) {
            // A deleted service with the same id left it.
            $link = null;
        }
        $unfinished = $link?->hostname === $portal->primaryHost
            ? self::unfinished($link, $service['servertype'] === Version::MODULE)
            : null;
        if ($unfinished !== null) {
            return sprintf($unfinished, $service['id'], ClientName::of($service), $service['userid']);
        }

        return sprintf(
            'Service #%d (%s) of %s (#%d) already has this portal\'s address or tenant id, so importing would bill it '
            . 'twice. Anyone can order an address. If the portal is this client\'s, %sput the tenant id %s in the '
            . 'service\'s Username, choose the Sign.net server, save, and click "Link existing portal": they then '
            . 'control the portal. If it is not, correct the service\'s Portal address, Domain and Username first, or '
            . 'set its Status to Cancelled if they no longer have it.%s',
            $service['id'],
            $service['domainstatus'],
            ClientName::of($service),
            $service['userid'],
            self::toHaveTheButton((string) $service['servertype']),
            $portal->tenantId,
            $service['domainstatus'] === 'Pending' && $link === null
                ? ' If an import made it more than five minutes ago, it was cut off: cancel its order, then import '
                    . 'the portal again.'
                : '',
        );
    }

    /**
     * @param string $module That of the service's product; empty when it has none.
     *
     * @return string What to do before the service has "Link existing portal", which only this module's do.
     */
    private static function toHaveTheButton(string $module): string
    {
        return match (true) {
            $module === Version::MODULE => '',
            in_array($module, WhmcsCatalogue::LINKABLE_MODULES, true) => 'link its product to a package on the '
                . 'Packages tab, then ',
            default => 'move the service to a product that sells one of your packages, then ',
        };
    }

    /**
     * @param bool $hasCreate Whether the service's product is one of this module, so that its Create is.
     *
     * @return string|null What to do about a service that was getting the portal when something stopped it, for its id,
     *     client and client id; null when nothing did.
     */
    private static function unfinished(ServiceLink $link, bool $hasCreate): ?string
    {
        return match (true) {
            $link->lastError === PortalImport::RUNNING => 'This portal is being imported to service #%d of %s (#%d). '
                . 'If that began more than five minutes ago, it was cut off: cancel that service\'s order, then import '
                . 'the portal again.',
            $link->lastError === PortalImport::STOPPED => 'The import of this portal to service #%d of %s (#%d) did '
                . 'not finish. Cancel that service\'s order, then import the portal again.',
            $hasCreate && $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN => 'Service #%d of %s (#%d) may have '
                . 'made this portal: Sign.net never answered its Create. Run Create on that service again. If it made '
                . 'the portal, that links the two.',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $service The one with the link's service id, which may be a newer one than its own.
     */
    private static function heldBy(array $service, ServiceLink $link, string $tenantId): ServiceInTheWay
    {
        $isItsService = WhmcsServices::has($link);
        $hasEnded = in_array($service['domainstatus'], WhmcsServices::ENDED_STATUSES, true);
        $why = match (true) {
            !$isItsService => 'WHMCS has given the id of this portal\'s deleted service to service #%1$d. Click '
                . '"Unlink (keeps the portal)" on that service first, then import the portal.',
            $hasEnded => 'Service #%1$d (%2$s) is still linked to this portal, but WHMCS no longer bills it. To bill '
                . 'the portal again, for the same client or another, click "Unlink (keeps the portal)" on that service '
                . 'first, then import the portal.',
            !$link->isLive() => 'Service #%1$d (%2$s) had this portal until it was recorded as deleted, and WHMCS may '
                . 'still bill its client for it. If the portal is still theirs, put the tenant id %3$s in the '
                . 'service\'s Username, choose the Sign.net server, save, and click "Link existing portal". If it is '
                . 'not, set the service\'s Status to Cancelled, then import the portal.',
            default => 'Service #%1$d manages this portal.',
        };

        return self::found(
            $service,
            sprintf($why, $service['id'], $service['domainstatus'], $tenantId),
            $isItsService && !$hasEnded && $link->isLive(),
        );
    }

    /**
     * A service WHMCS has not ended that has the portal's tenant id in Username, or its address in Domain, which is
     * where "Link existing portal" looks, or one without a portal that is for that address. A service of another module
     * that has only the address, such as web hosting on the same domain, has nothing to do with the portal.
     *
     * @return array<string, mixed>|null
     */
    private function naming(PrivateLabelSummary|PrivateLabel $portal): ?array
    {
        $orders = ($this->addresses ??= OrderedAddresses::read())->servicesFor($portal);
        $domains = self::asPasted(array_filter([$portal->primaryHost, $portal->customDomain], 'is_string'));
        $hasTheAddress = static function (Builder $query) use ($domains): void {
            $query->whereIn('tblhosting.domain', $domains)->where(static function (Builder $query): void {
                $query->whereIn('tblproducts.servertype', WhmcsCatalogue::LINKABLE_MODULES)
                    ->orWhereNull('tblproducts.servertype');
            });
        };

        return Rows::first(
            self::services()
                ->whereNotIn('tblhosting.domainstatus', WhmcsServices::ENDED_STATUSES)
                ->where(static function (Builder $query) use ($orders, $portal, $hasTheAddress): void {
                    $query->whereIn('tblhosting.id', $orders)
                        ->orWhere('tblhosting.username', $portal->tenantId)
                        ->orWhere($hasTheAddress);
                })
                ->orderBy('tblhosting.id'),
        );
    }

    /**
     * @param array<string> $addresses
     *
     * @return list<string> Each address as it is, and as a browser's address bar gives it.
     */
    private static function asPasted(array $addresses): array
    {
        $pasted = [];
        foreach ($addresses as $address) {
            foreach (['', 'https://', 'http://'] as $scheme) {
                array_push($pasted, $scheme . $address, $scheme . $address . '/');
            }
        }

        return $pasted;
    }

    private static function services(): Builder
    {
        return Capsule::table('tblhosting')
            ->leftJoin('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->leftJoin('tblclients', 'tblclients.id', '=', 'tblhosting.userid')
            ->select(
                'tblhosting.id',
                'tblhosting.userid',
                'tblhosting.domainstatus',
                'tblproducts.servertype',
                'tblclients.companyname',
                'tblclients.firstname',
                'tblclients.lastname',
            );
    }

    /**
     * @param array<string, mixed> $service
     */
    private static function found(array $service, string $why, bool $isManager = false): ServiceInTheWay
    {
        return new ServiceInTheWay((int) $service['id'], (int) $service['userid'], $why, $isManager);
    }
}
