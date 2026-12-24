<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Exception\ApiException;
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
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Provisioning\PortalDeletion;
use SignNet\Whmcs\Provisioning\PortalSuspension;
use SignNet\Whmcs\Provisioning\ProvisionService;
use SignNet\Whmcs\Provisioning\WhmcsSuspension;

/**
 * The service page's Sign.net buttons, and the client area's "Check again".
 */
final class CustomActions
{
    /** What "Check again" answers within a minute of the last attempt. */
    public const CHECK_LATER = 'You can check again in a minute.';

    private const DNS_CHECK_INTERVAL_SECONDS = 60;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly ServiceRepository $links,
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
        $label = PortalCache::get($this->client, $link, true);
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
        PortalCache::forget((string) $link->tenantId);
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
     * Sends the portal's owner a new set-password email; Sign.net allows one every five minutes.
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
        $owner = PortalCache::get($this->client, $link)->owner;
        if ($owner === null) {
            return 'The portal has no owner to invite. If it has no users at all, click "Unlink (keeps the portal)", '
                . 'then "Link existing portal", which makes the client its owner. Otherwise ask Sign.net to make one '
                . 'of its users an administrator.';
        }
        $this->client->resendInvite((string) $link->tenantId, $owner->userId);
        logActivity(
            sprintf('Sign.net: set-password email resent to the owner of %s.', $link->hostname),
            (int) ($params['userid'] ?? 0),
        );

        return ProvisionService::SUCCESS;
    }

    /**
     * Links the service to a portal that already exists. The portal may have been made anywhere, for
     * anyone, so the activity log names its owner.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException When Username and Domain disagree.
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
        $holder = $this->links->findByTenant($label->tenantId);
        if ($holder !== null && $holder->serviceId !== $serviceId) {
            return sprintf('That portal is linked to service #%d.', $holder->serviceId);
        }
        $this->takeOver($link, $label, $params);

        return ProvisionService::SUCCESS;
    }

    /**
     * Stops the service managing its portal, leaving the portal itself as it is. It also unlinks the
     * portal a deleted service left on the id WHMCS has given this one, so that this service can have
     * its own.
     *
     * @param array<string, mixed> $params
     *
     * @throws PlanException
     */
    public function unlinkPortal(array $params): string
    {
        $link = self::managing($this->links->find((int) $params['serviceid']));
        WhmcsServices::forgetPortal($link);
        $this->links->save($link->with([
            'tenantId' => null,
            'state' => ServiceLink::STATE_UNLINKED,
            'attemptState' => ServiceLink::ATTEMPT_NONE,
            'packageState' => ServiceLink::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
            'suspendAttemptAt' => null,
            'whmcsSuspendedAt' => null,
        ]));
        PortalCache::forget((string) $link->tenantId);
        logActivity(sprintf(
            'Sign.net: service #%d unlinked from the portal %s (tenant %s); the portal itself was not changed.',
            $link->serviceId,
            $link->hostname,
            (string) $link->tenantId,
        ), (int) ($params['userid'] ?? 0));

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
        $setup = PortalCache::get($this->client, $link, true)->domainSetup;
        if (!$setup->attached && !DomainState::isReady($link->domainSetup)) {
            $setup = $this->client->attachDomain((string) $link->tenantId);
            PortalCache::forget((string) $link->tenantId);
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
        $portal = $this->client->getPrivateLabel($label->tenantId);
        $ownerEmail = $portal->owner === null && $portal->memberCount === 0
            ? (new MissingOwner($this->client))->add($portal, $params)
            : $portal->owner->email ?? '';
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
            'packageState' => ServiceLink::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
        ]);
        WhmcsServices::showPortal($link);
        $this->links->save($link);
        logActivity(sprintf(
            'Sign.net: service #%d linked to the existing portal %s, %s.',
            $link->serviceId,
            $link->hostname,
            $ownerEmail === '' ? 'which has no owner account' : 'owned by ' . $ownerEmail,
        ), (int) ($params['userid'] ?? 0));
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
        return self::managing($this->links->forService((int) $params['serviceid']));
    }

    /**
     * @throws PlanException When the link manages no portal.
     */
    private static function managing(?ServiceLink $link): ServiceLink
    {
        if ($link === null || !$link->isLinked()) {
            throw new PlanException('This service has no Sign.net portal.');
        }
        if (!$link->isLive()) {
            throw new PlanException(PortalDeletion::MESSAGE);
        }

        return $link;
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
