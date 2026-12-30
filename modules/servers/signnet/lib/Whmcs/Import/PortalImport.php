<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Module\PortalCache;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Provisioning\HostnameNormalizer;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\OrderDetails;
use SignNet\Whmcs\Provisioning\ServiceLock;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Turns a portal no service manages into a client's service: a real WHMCS order, accepted without running Create,
 * whose service is linked to the portal last. Whatever stops it before that leaves the portal as it is.
 */
final class PortalImport
{
    private const CLAIM = 'portal-import';

    /** Far longer than an import takes, for a claim whose import was cut off. RUNNING names it in words. */
    private const CLAIM_SECONDS = 300;

    /**
     * What the dashboard and the service's own page say while an import runs, and after one was cut off. The two look
     * the same, and an order cancelled while its import still runs may take the portal with it.
     */
    public const RUNNING = 'This portal is being imported. If that began more than five minutes ago, it was cut off: '
        . 'cancel the service\'s order, then import the portal again.';

    /** What they say once an import has stopped before the service was linked. */
    public const STOPPED = 'This portal\'s import did not finish. WHMCS\'s activity log says why. Cancel the '
        . 'service\'s order, then import the portal again.';

    private static bool $isRunning = false;

    public function __construct(private readonly ServiceRepository $links)
    {
    }

    /**
     * Whether this request is importing a portal. The checkout rules stand aside then: they are for customers, and
     * refuse an address that a service in this WHMCS has, or had.
     */
    public static function isRunning(): bool
    {
        return self::$isRunning;
    }

    /** Whether the link is that of an import that is running, was cut off or has stopped. */
    public static function isUnfinished(ServiceLink $link): bool
    {
        return in_array($link->lastError, [self::RUNNING, self::STOPPED], true);
    }

    /**
     * Only one import runs at a time: which service its order made is told by nothing but being new.
     *
     * @throws ImportException
     * @throws InvalidOrderException When the client cannot own a portal nobody is on.
     * @throws ApiException When Sign.net could not be asked about the portal. No order was placed.
     */
    public function run(ImportOrder $order): ImportedService
    {
        if (!Cache::claim(self::CLAIM, self::CLAIM_SECONDS)) {
            throw new ImportException('Another import is still running. Try again in a few minutes.');
        }
        self::$isRunning = true;
        try {
            // Closing the page must not leave an order half made.
            ignore_user_abort(true);

            return $this->import($order);
        } finally {
            self::$isRunning = false;
            Cache::forget(self::CLAIM);
        }
    }

    /**
     * @throws ImportException
     * @throws InvalidOrderException
     * @throws ApiException
     */
    private function import(ImportOrder $order): ImportedService
    {
        $portal = $this->portal($order);
        $calls = new OrderCalls($order, $portal);
        $newest = WhmcsServices::newestId();
        $refusal = null;
        try {
            $calls->place();
        } catch (\Throwable $error) {
            // WHMCS may have made the order all the same.
            $refusal = $error;
        }
        $serviceId = $this->madeAfter($newest, $order, $portal, $refusal);
        $orderId = (int) WhmcsServices::identity($serviceId)?->orderId;
        try {
            $this->begin($order, $portal, $calls, $serviceId);
            if ($refusal !== null) {
                throw $refusal;
            }
            $link = $this->finish($order, $calls, $serviceId, $orderId);
        } catch (\Throwable $error) {
            $reason = ErrorText::describe($error);
            logActivity(sprintf(
                'Sign.net: the import of %s stopped after WHMCS had made order #%d and service #%d: %s',
                $portal->primaryHost,
                $orderId,
                $serviceId,
                $reason,
            ), $order->client->id);
            $this->markStopped($serviceId);
            throw new ImportException($reason, $serviceId, $orderId, $error);
        }

        return new ImportedService(
            $serviceId,
            $orderId,
            $portal->primaryHost,
            $calls->terms($serviceId),
            $link->packageState === ServiceLink::PACKAGE_ASSIGNED,
            $order->offer->isFree() ? [] : $calls->unbilledAddons(),
            $link->ownerEmail,
            $portal->hasNobody() && $order->client->hasAddress($link->ownerEmail),
        );
    }

    /**
     * The portal as it is now, when nothing keeps it from being imported.
     *
     * @throws ImportException
     * @throws InvalidOrderException
     * @throws ApiException
     */
    private function portal(ImportOrder $order): PrivateLabel
    {
        $portal = (new PortalCache($order->serverId))->read(
            ClientFactory::fromServerId($order->serverId, Patience::OnePortal),
            $order->tenantId,
        );
        $inTheWay = (new PortalServices($this->links))->inTheWayOf($portal);
        if ($inTheWay !== null) {
            throw new ImportException($inTheWay->why);
        }
        // WHMCS prints a service's Domain as it is stored.
        if (!HostnameNormalizer::isValid($portal->primaryHost)) {
            throw new ImportException('Sign.net gave this portal an address that is not valid. Contact Sign.net.');
        }
        if ($portal->hasNobody()) {
            if (!$order->makesOwner) {
                throw new ImportException(
                    'Nobody is on this portal, so importing it makes the client its owner. Tick the box to agree.',
                );
            }
            OrderDetails::ownerFrom(['clientsdetails' => [
                'firstname' => $order->client->firstName,
                'lastname' => $order->client->lastName,
                'email' => $order->client->email,
            ]]);
        }

        return $portal;
    }

    /**
     * The service WHMCS made for the order. It is looked up rather than taken from WHMCS's answer, which may be an
     * error although WHMCS made it, or a success although it did not.
     *
     * @param int $newest The highest id a service had before the order.
     * @param \Throwable|null $refusal Why WHMCS says it did not place the order.
     *
     * @throws ImportException
     */
    private function madeAfter(int $newest, ImportOrder $order, PrivateLabel $portal, ?\Throwable $refusal): int
    {
        $made = WhmcsServices::madeAfter($newest, $order->client->id, $order->offer->productId);
        if ($refusal !== null) {
            // A new service that does not name the portal is one the client ordered in that moment.
            $naming = (new PortalServices($this->links))->inTheWayOf($portal);
            $made = array_values(array_intersect($made, [$naming?->serviceId]));
        }
        if ($made === [] && $refusal !== null) {
            throw new ImportException(
                'WHMCS did not place the order, so nothing was imported: ' . ErrorText::describe($refusal),
                previous: $refusal,
            );
        }
        if (count($made) !== 1) {
            $reason = sprintf(
                'WHMCS took the order, but the import could not tell which service it made. Under Orders, look for '
                . 'the one whose service has the Domain or Portal address %s, and cancel only that one before you try '
                . 'again.',
                $portal->primaryHost,
            );
            // Nothing else will say so once the page is closed, except the list of portals.
            logActivity(
                sprintf('Sign.net: the import of %s stopped: %s', $portal->primaryHost, $reason),
                $order->client->id,
            );
            throw new ImportException($reason);
        }

        return $made[0];
    }

    /**
     * Marks the service, so that its page, the dashboard and the list of portals say what to do with it until it is
     * linked. This comes before anything is done to the service: only an import cut off before this leaves an order
     * that the list alone speaks of. Next come the service's dates, even when it could not be marked, because WHMCS
     * would invoice it today.
     *
     * @throws \Throwable
     */
    private function begin(ImportOrder $order, PrivateLabel $portal, OrderCalls $calls, int $serviceId): void
    {
        $running = new ServiceLink(
            $serviceId,
            $order->serverId,
            hostname: $portal->primaryHost,
            lastError: self::RUNNING,
        );
        try {
            ServiceLock::run($serviceId, function () use ($running): ServiceLink {
                // Refuses an id WHMCS has used before, for a service that still manages a portal.
                $this->links->forService($running->serviceId);

                return $this->links->save($running);
            });
        } finally {
            $calls->settle($serviceId);
        }
    }

    private function markStopped(int $serviceId): void
    {
        try {
            $link = $this->links->find($serviceId);
            if ($link?->lastError === self::RUNNING) {
                $this->links->saveChanges($link, $link->with(['lastError' => self::STOPPED]));
            }
        } catch (\Throwable) {
            // Why the import stopped matters more, and RUNNING says what to do too.
        }
    }

    /**
     * @return ServiceLink The service's link, which now manages the portal.
     *
     * @throws ImportException
     */
    private function finish(ImportOrder $order, OrderCalls $calls, int $serviceId, int $orderId): ServiceLink
    {
        $calls->accept($orderId);
        // Again, because accepting the order may have changed them.
        $calls->settle($serviceId);
        $refusal = new ImportException('WHMCS did not run "Link existing portal" on the service.');
        try {
            $calls->link($serviceId);
        } catch (\Throwable $error) {
            $refusal = $error;
        }
        // Whatever came of the call, a service that manages the portal is not one to cancel.
        $link = $this->links->findByTenant($order->tenantId);

        return $link?->serviceId === $serviceId ? $link : throw $refusal;
    }
}
