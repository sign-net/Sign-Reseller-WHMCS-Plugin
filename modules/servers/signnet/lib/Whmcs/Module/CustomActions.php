<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\Model\DomainSetup;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Provisioning\HostnameNormalizer;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\MissingOwner;
use SignNet\Whmcs\Provisioning\OrderDetails;
use SignNet\Whmcs\Provisioning\PlanDiff;
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Provisioning\PortalSuspension;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Provisioning\ProvisionService;
use SignNet\Whmcs\Provisioning\WhmcsSuspension;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;

/**
 * The service page's buttons that call Sign.net, and the client area's "Check again".
 */
final class CustomActions
{
    /** What "Check again" answers within a minute of the last attempt: the key of what the customer is told. */
    public const CHECK_LATER = 'signnet_dns_check_later';

    private const DNS_CHECK_INTERVAL_SECONDS = 60;

    /**
     * @param PortalCache $portals What was read of the server's portals.
     */
    public function __construct(
        private readonly ResellerClient $client,
        private readonly ServiceRepository $links,
        private readonly PortalCache $portals,
    ) {
    }

    /**
     * Reads the portal from Sign.net now, rather than within the minute.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     * @throws ApiException
     */
    public function refresh(array $params): string
    {
        $link = $this->linked($params);
        $label = $this->portals->read($this->client, (string) $link->tenantId);
        // Two saves, so that a page that saved the domain meanwhile does not keep the suspension from being recorded.
        $this->links->saveChanges($link, WhmcsSuspension::observe($link, PortalSuspension::of($label)));
        $this->saveDomain($link, $label->domainSetup);

        return ProvisionService::SUCCESS;
    }

    /**
     * Asks the hosting platform to serve the portal's hostname again, for when attaching failed.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     * @throws ApiException
     */
    public function retryDomainAttach(array $params): string
    {
        $link = $this->linked($params);
        $setup = $this->client->attachDomain((string) $link->tenantId);
        $this->saveDomain($link, $setup);
        $this->portals->forget((string) $link->tenantId);
        if (!$setup->attached) {
            return sprintf(
                'Sign.net could not attach %s yet%s',
                $link->hostname,
                $setup->note === null ? '.' : ': ' . $setup->note,
            );
        }

        return ProvisionService::SUCCESS;
    }

    /**
     * Sends the portal's owner a new set-password email, which Sign.net allows only so often.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     * @throws ApiException
     */
    public function resendOwnerInvite(array $params): string
    {
        $link = $this->linked($params);
        $owner = $this->portals->read($this->client, (string) $link->tenantId)->owner;
        if ($owner === null) {
            return 'The portal has no owner to invite. ' . MissingOwner::ADVICE;
        }
        $this->client->resendInvite((string) $link->tenantId, $owner->userId);
        $this->links->saveChanges($link, $link->with(['ownerNotEmailedAt' => null]));
        logActivity(
            sprintf('Sign.net: set-password email resent to the owner of %s.', $link->hostname),
            (int) ($params['userid'] ?? 0),
        );

        return ProvisionService::SUCCESS;
    }

    /**
     * Links the service to a portal that already exists. The portal may have been made anywhere, for
     * anyone, so the activity log names its owner. One whose service does not hold it any more, as when
     * WHMCS has deleted that service, moves here, because no page is left to unlink it from.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException When Username and Domain disagree, or another service holds the portal.
     * @throws OrphanedLinkException
     * @throws ApiException
     * @throws PlanException When the portal has nobody on it and the client could not be made its owner.
     * @throws InvalidOrderException
     */
    public function linkPortal(array $params): string
    {
        $serviceId = (int) $params['serviceid'];
        $link = $this->links->forService($serviceId)
            ?? new ServiceLink($serviceId, (int) ($params['serverid'] ?? 0));
        if ($link->isLive()) {
            return 'This service already manages a portal. Unlink it first.';
        }
        $label = $this->findPortal($link, $params);
        if ($label === null) {
            return 'No portal of yours matches the tenant id in Username or the hostname in Domain.';
        }
        // Before Sign.net is asked for anything, such as a new owner.
        $this->formerLink($label->tenantId, $serviceId);
        $this->takeOver($link, $label, $params);

        return ProvisionService::SUCCESS;
    }

    /**
     * The customer's "Check again": reads the portal's domain setup now, and asks for the hostname
     * to be attached if it is not yet. Once a minute per service, whatever the outcome, so a check
     * that fails cannot be repeated any faster.
     *
     * An address that was live is only read again: "not attached" may just mean that Sign.net could not read its
     * hosting, and attaching what is attached changes nothing. If it really is no longer attached, the
     * administrator has "Retry domain attach".
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     * @throws ApiException
     */
    public function checkDomain(array $params): string
    {
        if (!Cache::claim('dns-check:' . (int) $params['serviceid'], self::DNS_CHECK_INTERVAL_SECONDS)) {
            return self::CHECK_LATER;
        }
        $link = $this->linked($params);
        $setup = $this->portals->read($this->client, (string) $link->tenantId)->domainSetup;
        if (!$setup->attached && !DomainState::isReady($link->domainSetup)) {
            $setup = $this->client->attachDomain((string) $link->tenantId);
            $this->portals->forget((string) $link->tenantId);
        }
        $this->saveDomain($link, $setup);

        return ProvisionService::SUCCESS;
    }

    /**
     * Links the service to the portal, which gets the client as its owner first when nobody is on it.
     *
     * @param array<string, mixed> $params
     *
     * @throws ApiException
     * @throws PlanException
     * @throws InvalidOrderException
     */
    private function takeOver(ServiceLink $link, PrivateLabelSummary $label, array $params): void
    {
        $portal = $this->portals->read($this->client, $label->tenantId);
        $ownerEmail = $portal->owner->email ?? '';
        if ($portal->hasNobody()) {
            $ownerEmail = (new MissingOwner($this->client))->add($portal, $params);
            $this->portals->forget($label->tenantId);
        }
        // Every field, an empty one too: the link may still hold those of a portal it named before, or of an
        // order that was held.
        $link = WhmcsSuspension::observe($link, PortalSuspension::of($portal))->with([
            'serverId' => (int) ($params['serverid'] ?? 0),
            'tenantId' => $label->tenantId,
            'hostname' => $label->primaryHost,
            'portalName' => $label->appName ?? '',
            'ownerEmail' => $ownerEmail,
            'domainSetup' => DomainState::toArray($portal->domainSetup),
            'attemptState' => ServiceLink::ATTEMPT_NONE,
            'attemptAt' => null,
            'packageState' => self::holdsItsOrder($portal->package, $params)
                ? ServiceLink::PACKAGE_ASSIGNED
                : ServiceLink::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
        ]);
        $former = $this->saveTakenOver($link);
        logActivity(sprintf(
            'Sign.net: service #%d linked to the existing portal %s, %s.%s',
            $link->serviceId,
            $link->hostname,
            $ownerEmail === '' ? 'which has no owner account' : 'owned by ' . $ownerEmail,
            $former === null ? '' : sprintf(' Service #%d no longer has it.', $former->serviceId),
        ), (int) ($params['userid'] ?? 0));
    }

    /**
     * Another request may have linked the portal while this one waited for Sign.net, or given the service that had it
     * another one, so who has it is read again first. MySQL ends one of two requests that link the same portal at
     * once, and that one tries again until it finds the portal linked. The link is saved before WHMCS's services,
     * which the two would otherwise lock in opposite orders and be ended for again.
     *
     * @return ServiceLink|null What the portal was taken over from.
     *
     * @throws PlanException When another service holds the portal by now.
     */
    private function saveTakenOver(ServiceLink $link): ?ServiceLink
    {
        $tries = 5;

        return Capsule::connection()->transaction(function () use ($link): ?ServiceLink {
            $tenantId = (string) $link->tenantId;
            $former = $this->formerLink($tenantId, $link->serviceId);
            $this->links->takeOver($link, $former);
            WhmcsServices::showPortal($link);
            WhmcsServices::forgetElsewhere($link);
            // What the portal used past its package so far is not this customer's to pay.
            (new UsageRepository())->forget($tenantId);

            return $former;
        }, $tries);
    }

    /**
     * @return ServiceLink|null The link of another service that names the portal but does not hold it any more: only
     *     one can.
     *
     * @throws PlanException When another service holds the portal.
     */
    private function formerLink(string $tenantId, int $serviceId): ?ServiceLink
    {
        $link = $this->links->lockByTenant($tenantId);
        if ($link === null || $link->serviceId === $serviceId) {
            return null;
        }
        if (WhmcsServices::holds($link)) {
            throw new PlanException(sprintf('That portal is linked to service #%d.', $link->serviceId));
        }

        return $link;
    }

    /**
     * Whether the portal already holds the package and add-ons the service sells, so "Apply plan" has nothing to do.
     *
     * @param array<string, mixed> $params
     */
    private static function holdsItsOrder(?Assignment $held, array $params): bool
    {
        $ids = [];
        foreach ($held->addons ?? [] as $addon) {
            $ids[strtoupper($addon->code)] = $addon->addonId;
        }
        $ordered = [];
        foreach (OrderDetails::addonQuantitiesFrom($params) as $code => $quantity) {
            // An add-on the portal does not hold has no id here, and is missing under its code all the same.
            $ordered[$ids[$code] ?? (string) $code] = $quantity;
        }

        return PlanDiff::between($held, (string) ProductSettings::fromParams($params)->packageId, $ordered)->isEmpty();
    }

    private function saveDomain(ServiceLink $link, DomainSetup $answer): void
    {
        $this->links->saveChanges(
            $link,
            $link->with(['domainSetup' => DomainState::furthest($link->domainSetup, $answer)]),
        );
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws PlanException When the service manages no portal.
     * @throws OrphanedLinkException
     */
    private function linked(array $params): ServiceLink
    {
        return ManagedPortal::link($this->links->forService((int) $params['serviceid']));
    }

    /**
     * The portal whose tenant id is in the service's Username field, or else whose address or custom
     * domain is in its Domain field. A tenant id no portal has says nothing: Username goes on holding
     * the one of a portal since deleted.
     *
     * The fields of an unlinked service may still name the portal it managed before: Unlink leaves its
     * address in Domain, and version 1.1.0 left its tenant id in Username too. So that portal is linked
     * again only when neither field names anything else.
     *
     * @param array<string, mixed> $params
     *
     * @throws ApiException
     * @throws PlanException When Username and Domain disagree.
     */
    private function findPortal(ServiceLink $link, array $params): ?PrivateLabelSummary
    {
        $username = strtolower(trim((string) ($params['username'] ?? '')));
        $domain = trim((string) ($params['domain'] ?? ''));
        $hostname = self::hostnameIn($domain);
        $byTenantId = null;
        $byAddress = null;
        foreach ($this->client->listPrivateLabels() as $label) {
            if ($label->tenantId === $username) {
                $byTenantId = $label;
            }
            if ($hostname !== null && in_array($hostname, [$label->primaryHost, $label->customDomain], true)) {
                $byAddress = $label;
            }
        }
        $portal = $byTenantId ?? $byAddress;
        // WHMCS may put a name of its own in Username, which is no tenant id.
        $hasTenantId = preg_match(WhmcsServices::TENANT_ID_PATTERN, $username) === 1;
        $isMixedUp = $hasTenantId && $domain !== '' && $byTenantId !== $byAddress;
        $isEarlierOne = $link->state === ServiceLink::STATE_UNLINKED && $portal?->primaryHost === $link->hostname;
        if ($isMixedUp && $isEarlierOne) {
            throw new PlanException(
                'Username and Domain do not name the same portal. Correct or empty the wrong one, save, and try again.',
            );
        }

        return $portal;
    }

    /**
     * The hostname in the service's Domain field, read as Create reads an address; null when it holds none.
     */
    private static function hostnameIn(string $domain): ?string
    {
        try {
            return HostnameNormalizer::normalize($domain);
        } catch (InvalidOrderException) {
            return null;
        }
    }
}
