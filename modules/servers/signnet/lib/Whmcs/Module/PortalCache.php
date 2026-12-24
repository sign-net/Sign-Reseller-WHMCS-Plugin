<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\ForbiddenException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\Model\DnsRecord;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Support\ErrorText;

/**
 * A server's portals as Sign.net reports them, each read at most once a minute: the service page and
 * the client area are opened far more often than a portal changes. What one server's API key was
 * told about a portal is never shown for another's, which may be told something else.
 *
 * Some failed reads are remembered too, so a page opened again and again does not spend the rate
 * limits every order shares: Sign.net rate limiting, failing, out of reach, or saying the portal is
 * not this reseller's, for a minute or as long as Sign.net asks. Other refusals, such as a key that
 * lacks a scope, are for an administrator to fix and are asked about again on the next view.
 *
 * A command asks Sign.net whatever a page was told, and the next page shows what it read.
 */
final class PortalCache
{
    private const TTL_SECONDS = 60;
    private const UNAVAILABLE_TTL_SECONDS = 60;
    private const RATE_LIMITED_MAX_TTL_SECONDS = 3_600;

    public function __construct(private readonly int $serverId)
    {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public static function ofServer(array $params): self
    {
        return new self((int) ($params['serverid'] ?? 0));
    }

    /**
     * The portal for a page.
     *
     * @param ResellerClient $client With the server's API key.
     *
     * @throws PrivateLabelGoneException When the portal was deleted.
     * @throws PortalUnavailableException When a recent read failed, until it is tried again.
     * @throws ApiException
     */
    public function get(ResellerClient $client, string $tenantId): PrivateLabel
    {
        return self::remembered(Cache::get($this->key($tenantId))) ?? $this->read($client, $tenantId);
    }

    /**
     * The portal for a command: read from Sign.net now.
     *
     * @param ResellerClient $client With the server's API key.
     *
     * @throws PrivateLabelGoneException When the portal was deleted.
     * @throws ApiException
     */
    public function read(ResellerClient $client, string $tenantId): PrivateLabel
    {
        $key = $this->key($tenantId);
        try {
            $label = $client->getPrivateLabel($tenantId);
        } catch (ApiException $exception) {
            if (self::isRemembered($exception)) {
                Cache::put($key, ['unavailable' => ErrorText::describe($exception)], self::unavailableTtl($exception));
            }
            throw $exception;
        }
        Cache::put($key, self::toArray($label), self::TTL_SECONDS);

        return $label;
    }

    public function forget(string $tenantId): void
    {
        Cache::forget($this->key($tenantId));
    }

    /**
     * @param array<mixed>|null $cached
     *
     * @throws PortalUnavailableException
     */
    private static function remembered(?array $cached): ?PrivateLabel
    {
        if ($cached === null) {
            return null;
        }
        if (isset($cached['unavailable'])) {
            throw new PortalUnavailableException(is_string($cached['unavailable']) ? $cached['unavailable'] : '');
        }
        try {
            return PrivateLabel::fromArray($cached);
        } catch (\UnexpectedValueException) {
            // Written by an older version of the plugin: read it again.
            return null;
        }
    }

    private static function isRemembered(ApiException $exception): bool
    {
        return $exception instanceof RateLimitedException
            || $exception instanceof ServerException
            || $exception instanceof TransportException
            || ($exception instanceof ForbiddenException && $exception->errorCode === ErrorCode::FORBIDDEN);
    }

    /**
     * A minute, or as long as Sign.net asks when it is rate limiting, up to an hour.
     */
    private static function unavailableTtl(ApiException $exception): int
    {
        $retryAfter = $exception instanceof RateLimitedException ? (int) $exception->retryAfterSeconds : 0;

        return min(max(self::UNAVAILABLE_TTL_SECONDS, $retryAfter), self::RATE_LIMITED_MAX_TTL_SECONDS);
    }

    private function key(string $tenantId): string
    {
        return 'portal:' . $this->serverId . ':' . $tenantId;
    }

    /**
     * The portal in the API's own format, so reading it back goes through the API client's checks.
     *
     * @return array<string, mixed>
     */
    private static function toArray(PrivateLabel $label): array
    {
        return [
            'tenantId' => $label->tenantId,
            'primaryHost' => $label->primaryHost,
            'customDomain' => $label->customDomain,
            'status' => $label->status,
            'createdAt' => $label->createdAt,
            'suspendedAt' => $label->suspendedAt,
            'suspendedBy' => $label->suspendedBy,
            'suspendReason' => $label->suspendReason,
            'owner' => $label->owner === null ? null : [
                'userId' => $label->owner->userId,
                'email' => $label->owner->email,
                'firstName' => $label->owner->firstName,
                'lastName' => $label->owner->lastName,
            ],
            'memberCount' => $label->memberCount,
            'assignment' => $label->package === null ? null : self::assignmentToArray($label->package),
            'domainSetup' => [
                'attached' => $label->domainSetup->attached,
                'verified' => $label->domainSetup->verified,
                'records' => array_map(
                    static fn (DnsRecord $record): array => [
                        'type' => $record->type,
                        'name' => $record->name,
                        'value' => $record->value,
                    ],
                    $label->domainSetup->records,
                ),
                'note' => $label->domainSetup->note,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function assignmentToArray(Assignment $assignment): array
    {
        return [
            'id' => $assignment->assignmentId,
            'packageId' => $assignment->packageId,
            'packageCode' => $assignment->code,
            'packageName' => $assignment->name,
            'currency' => $assignment->currency,
            'assignedAt' => $assignment->assignedAt,
            'addons' => array_map(
                static fn (AssignedAddon $addon): array => [
                    'subscriptionAddonId' => $addon->subscriptionAddonId,
                    'addonId' => $addon->addonId,
                    'code' => $addon->code,
                    'name' => $addon->name,
                    'quantity' => $addon->quantity,
                ],
                $assignment->addons,
            ),
            'allocated' => $assignment->allocated,
        ];
    }
}
