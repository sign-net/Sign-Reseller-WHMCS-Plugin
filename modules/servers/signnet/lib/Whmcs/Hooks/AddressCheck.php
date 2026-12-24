<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Module\PortalCache;
use SignNet\Whmcs\Module\PortalUnavailableException;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Provisioning\PortalDeletion;

/**
 * Asks Sign.net about the portals still waiting for their DNS, whenever WHMCS's cron runs (AfterCronJob). Sign.net
 * looks at a portal's address only when it is asked about that portal, so without this one whose client added the
 * DNS records later counted as not connected until somebody opened its service.
 */
final class AddressCheck
{
    /** Few enough that a cron run is hardly longer for them, and that orders keep Sign.net's rate limits. */
    private const PORTALS_A_RUN = 5;
    private const SECONDS_BETWEEN_CHECKS = 3_600;

    /**
     * In no fixed order, so that each portal gets its turn however many are waiting.
     */
    public function run(): void
    {
        Schema::ensure();
        $links = new ServiceRepository();
        $asked = 0;
        $waiting = $links->all();
        shuffle($waiting);
        foreach ($waiting as $link) {
            if ($asked === self::PORTALS_A_RUN) {
                return;
            }
            $serverId = self::isDue($link) ? WhmcsServices::serverOf($link) : null;
            if ($serverId === null) {
                continue;
            }
            $asked++;
            try {
                self::check($links, $link, $serverId);
            } catch (PrivateLabelGoneException) {
                (new PortalDeletion($links))->record($link, 0);
            } catch (\InvalidArgumentException) {
                // Its server was removed from WHMCS.
                continue;
            } catch (ApiException | PortalUnavailableException) {
                // The module log has the failed call. Sign.net may well refuse the others too, so they wait.
                return;
            }
        }
    }

    private static function isDue(ServiceLink $link): bool
    {
        return $link->state === ServiceLink::STATE_ACTIVE
            && $link->tenantId !== null
            && !DomainState::isReady($link->domainSetup)
            && Cache::claim('address:' . $link->tenantId, self::SECONDS_BETWEEN_CHECKS);
    }

    private static function check(ServiceRepository $links, ServiceLink $link, int $serverId): void
    {
        $client = ClientFactory::fromServerId($serverId, Patience::OnePortal);
        $label = (new PortalCache($serverId))->get($client, (string) $link->tenantId);
        $links->saveChanges(
            $link,
            $link->with(['domainSetup' => DomainState::furthest($link->domainSetup, $label->domainSetup)]),
        );
    }
}
