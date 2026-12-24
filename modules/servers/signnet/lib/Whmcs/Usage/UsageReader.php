<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\Utilisation;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\NamedLock;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Patience;

/**
 * Reads what every portal of one Sign.net server used, and keeps it. Pages and WHMCS's usage billing answer from
 * what is kept, so opening one neither waits for Sign.net nor spends the rate limits orders share.
 */
final class UsageReader
{
    /** Just under an hour, so that a cron run once an hour reads every time. */
    public const HOURLY = 3_300;

    /** For WHMCS, which asks before it writes down what to charge. */
    public const RECENT = 300;

    /** How long a read that failed, or was cut short, is not tried again. */
    private const RETRY_SECONDS = 600;
    private const LOCK_WAIT_SECONDS = 15;
    private const REMEMBERED_SECONDS = 86_400;

    private readonly ServiceRepository $links;
    private readonly UsageRepository $kept;

    public function __construct(private readonly int $serverId)
    {
        $this->links = new ServiceRepository();
        $this->kept = new UsageRepository();
    }

    /**
     * Reads Sign.net, unless it was read in the last $maxAgeSeconds or another process is reading it now. A read
     * that fails leaves what is kept as it was; the module log has the failed call.
     */
    public function refresh(int $maxAgeSeconds): void
    {
        NamedLock::run($this->lockName(), 0, function () use ($maxAgeSeconds): void {
            if ($this->isDue($maxAgeSeconds)) {
                $this->read();
            }
        });
    }

    /**
     * Has the next cron run read Sign.net however lately it was read, for when what a portal holds has just changed.
     */
    public function readSoon(): void
    {
        $this->remember((int) ((Cache::get($this->cacheKey()) ?? [])['retryAt'] ?? 0), 0);
    }

    /**
     * What each portal of the server used past its package so far this month, taken as told to WHMCS: next month
     * leaves it out. Nothing when another process holds what is kept for too long, since what is not taken as
     * told would be charged again.
     *
     * A deleted portal is told of too while WHMCS bills its service: WHMCS would go on charging the seats and
     * templates it was last told of.
     *
     * @return array<string, ExtraCharges> By tenant id.
     */
    public function tellAll(): array
    {
        $deleted = $this->links->deletedYetBilled($this->serverId);

        return $this->tell([...array_keys($this->links->liveOnServer($this->serverId)), ...$deleted], $deleted);
    }

    /**
     * As tellAll(), for one portal, one since deleted included. Null when nothing is kept of it.
     */
    public function tellOne(string $tenantId): ?ExtraCharges
    {
        return $this->tell([$tenantId])[$tenantId] ?? null;
    }

    /**
     * @param list<string> $tenantIds
     * @param list<string> $gone Those of them whose portals were deleted.
     *
     * @return array<string, ExtraCharges>
     */
    private function tell(array $tenantIds, array $gone = []): array
    {
        return NamedLock::run($this->lockName(), self::LOCK_WAIT_SECONDS, function () use ($tenantIds, $gone): array {
            $this->letGo($gone);
            $told = [];
            foreach ($tenantIds as $tenantId) {
                $use = $this->kept->find($tenantId)?->toldFor(date('Y-m'));
                if ($use !== null) {
                    $this->kept->save($use);
                    $told[$tenantId] = $use->extra;
                }
            }

            return $told;
        }) ?? [];
    }

    private function read(): void
    {
        $this->remember(time() + self::RETRY_SECONDS);
        try {
            $client = ClientFactory::fromServerId($this->serverId, Patience::Page);
            $utilisation = $client->getUtilisation();
            $quota = $client->getQuota();
        } catch (RateLimitedException $exception) {
            $this->remember(time() + max(self::RETRY_SECONDS, (int) $exception->retryAfterSeconds));

            return;
        } catch (ApiException | \InvalidArgumentException) {
            return;
        }
        // Without a plan nothing is counted. A cycle that ended between the two answers is read next time.
        if ($utilisation->cycleStart !== null && $utilisation->cycleStart === $quota->windowFrom) {
            $this->keep($utilisation->cycleStart, $utilisation, $quota);
        }
        $this->remember(0, time());
    }

    private function keep(int $cycleStart, Utilisation $utilisation, Quota $quota): void
    {
        $links = $this->links->liveOnServer($this->serverId);
        $settings = WhmcsServices::productSettings();
        foreach ($utilisation->privateLabels as $label) {
            $link = $links[$label->tenantId] ?? null;
            $inCycle = $quota->privateLabel($label->tenantId);
            if ($link === null || $inCycle === null) {
                continue;
            }
            $reading = UsageReading::of($cycleStart, $utilisation, $label, $inCycle);
            $isCharged = ($settings[$link->serviceId] ?? null)?->chargesExtraUse() ?? false;
            $this->kept->save(new PortalUse($label->tenantId, $reading, $isCharged
                ? $this->extraSoFar($link)->after($reading, self::holdsItsOrder($link, $reading))
                : new ExtraCharges()));
        }
        $this->letGo(array_values(array_filter(
            array_keys($links),
            static fn (string $tenantId): bool => $quota->privateLabel($tenantId) === null,
        )));
    }

    /**
     * Nobody has a seat on these portals any more.
     *
     * @param list<string> $tenantIds
     */
    private function letGo(array $tenantIds): void
    {
        foreach ($tenantIds as $tenantId) {
            $use = $this->kept->find($tenantId);
            if ($use !== null) {
                $this->kept->save($use->ofGonePortal());
            }
        }
    }

    private function extraSoFar(ServiceLink $link): ExtraCharges
    {
        return $this->kept->find((string) $link->tenantId)->extra ?? new ExtraCharges();
    }

    private static function holdsItsOrder(ServiceLink $link, UsageReading $reading): bool
    {
        return $link->packageState === ServiceLink::PACKAGE_ASSIGNED && $reading->hasPackage();
    }

    private function isDue(int $maxAgeSeconds): bool
    {
        $last = Cache::get($this->cacheKey()) ?? [];

        return time() >= (int) ($last['retryAt'] ?? 0) && time() - (int) ($last['readAt'] ?? 0) >= $maxAgeSeconds;
    }

    /**
     * @param int $retryAt Not to be read again before this.
     * @param int|null $readAt When it was last read; null to leave that as it was.
     */
    private function remember(int $retryAt, ?int $readAt = null): void
    {
        $readAt ??= (int) ((Cache::get($this->cacheKey()) ?? [])['readAt'] ?? 0);
        Cache::put($this->cacheKey(), ['retryAt' => $retryAt, 'readAt' => $readAt], self::REMEMBERED_SECONDS);
    }

    private function cacheKey(): string
    {
        return 'usage-read:' . $this->serverId;
    }

    private function lockName(): string
    {
        return 'usage:' . $this->serverId;
    }
}
