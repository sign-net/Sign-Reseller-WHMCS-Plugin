<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\ForbiddenException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Support\ErrorText;

/**
 * A failed read, kept in place of its answer, so that a page opened again and again does not spend the rate limits
 * every order shares.
 */
final class FailedRead
{
    private const TTL_SECONDS = 60;
    private const RATE_LIMITED_MAX_TTL_SECONDS = 3_600;

    public static function keep(string $cacheKey, ApiException $exception): void
    {
        if (self::isKept($exception)) {
            Cache::put($cacheKey, ['unavailable' => ErrorText::describe($exception)], self::ttl($exception));
        }
    }

    /**
     * @param array<mixed>|null $kept What the cache holds of the read.
     *
     * @throws PortalUnavailableException When that is a failure.
     */
    public static function check(?array $kept): void
    {
        if (isset($kept['unavailable'])) {
            throw new PortalUnavailableException(is_string($kept['unavailable']) ? $kept['unavailable'] : '');
        }
    }

    private static function isKept(ApiException $exception): bool
    {
        return $exception instanceof RateLimitedException
            || $exception instanceof ServerException
            || $exception instanceof TransportException
            || ($exception instanceof ForbiddenException && $exception->errorCode === ErrorCode::FORBIDDEN);
    }

    /**
     * A minute, or as long as Sign.net asks when it is rate limiting, up to an hour.
     */
    private static function ttl(ApiException $exception): int
    {
        $retryAfter = $exception instanceof RateLimitedException ? (int) $exception->retryAfterSeconds : 0;

        return min(max(self::TTL_SECONDS, $retryAfter), self::RATE_LIMITED_MAX_TTL_SECONDS);
    }
}
