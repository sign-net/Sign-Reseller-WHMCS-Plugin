<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Internal;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\AuthenticationException;
use SignNet\ResellerApi\Exception\ConflictException;
use SignNet\ResellerApi\Exception\EndpointNotAvailableException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\ForbiddenException;
use SignNet\ResellerApi\Exception\NotFoundException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Http\Response;
use SignNet\ResellerApi\Support\Clock;
use SignNet\ResellerApi\Support\RateLimitInfo;

/**
 * Turns a response that is not a success into the matching exception.
 *
 * The console answers almost every refusal with 400, so a 400 is told apart by its code: a state
 * that stands in the way is a conflict and something that does not exist is not found, as the
 * retired API's 409 and 404 were; anything else is a validation refusal.
 *
 * @internal
 */
final class ErrorMapper
{
    private const CONFLICT_CODES = [
        ErrorCode::HOST_TAKEN,
        ErrorCode::PRIVATE_LABEL_LIMIT_REACHED,
        ErrorCode::SUSPENDED_BY_PLATFORM,
        ErrorCode::CODE_IN_USE,
        ErrorCode::CATALOGUE_FULL,
        ErrorCode::ADDON_IN_USE,
        ErrorCode::PACKAGE_INACTIVE,
        ErrorCode::ADDON_INACTIVE,
        ErrorCode::NO_SUBSCRIPTION,
        ErrorCode::ALREADY_ASSIGNED,
        ErrorCode::ALREADY_ATTACHED,
        ErrorCode::CANNOT_REMOVE_OWNER,
        ErrorCode::SEAT_QUOTA_REACHED,
        ErrorCode::ALREADY_IN_DOMAIN,
    ];
    private const NOT_FOUND_CODES = [
        ErrorCode::PACKAGE_NOT_FOUND,
        ErrorCode::ADDON_NOT_FOUND,
        ErrorCode::USER_NOT_FOUND,
        ErrorCode::NOT_ASSIGNED,
        ErrorCode::NOT_FOUND,
        ErrorCode::DOMAIN_NOT_FOUND,
        // At 400 it is said of a portal named by its address that is not a live one of the caller's.
        ErrorCode::UNAUTHORIZED,
    ];

    public function __construct(private readonly Clock $clock)
    {
    }

    public function toException(Request $request, Response $response): ApiException
    {
        $status = $response->status;
        $error = ErrorBody::parse($response->body);
        $rateLimit = RateLimitInfo::fromHeaders($response->headers, $this->clock->now());
        $requestId = $request->header('X-Request-Id');
        $call = $request->method . ' ' . $request->target();

        if ($status === 429) {
            return $this->rateLimited($call, $error, $requestId, $rateLimit);
        }
        if ($status === 404 && $error->isRouteNotFound()) {
            return new EndpointNotAvailableException(
                sprintf(
                    'Sign.net API endpoint %s is not available on this server (HTTP 404); '
                    . 'the backend may be older than this client.',
                    $call,
                ),
                $status,
                $error->code,
                $requestId,
                $rateLimit,
                null,
                $error->message,
            );
        }
        if (!$error->isRecognized) {
            return new ServerException(
                sprintf('Sign.net API call %s failed with HTTP %d and an unrecognised response body.', $call, $status),
                $status,
                null,
                $requestId,
                $rateLimit,
            );
        }

        $message = sprintf(
            'Sign.net API call %s failed with HTTP %d%s.',
            $call,
            $status,
            $error->code === null ? '' : ' (' . $error->code . ')',
        );
        $class = self::exceptionClass($status, $error->code);

        return new $class($message, $status, $error->code, $requestId, $rateLimit, null, $error->message);
    }

    /**
     * @return class-string<ConflictException|NotFoundException|ValidationException|AuthenticationException
     *     |ForbiddenException|PrivateLabelGoneException|ServerException>
     */
    private static function exceptionClass(int $status, ?string $code): string
    {
        return match ($status) {
            400 => match (true) {
                in_array($code, self::CONFLICT_CODES, true) => ConflictException::class,
                in_array($code, self::NOT_FOUND_CODES, true) => NotFoundException::class,
                default => ValidationException::class,
            },
            401 => AuthenticationException::class,
            403 => ForbiddenException::class,
            404 => $code === ErrorCode::ACCOUNT_GONE ? PrivateLabelGoneException::class : NotFoundException::class,
            409 => ConflictException::class,
            default => ServerException::class,
        };
    }

    private function rateLimited(
        string $call,
        ErrorBody $error,
        ?string $requestId,
        ?RateLimitInfo $rateLimit,
    ): RateLimitedException {
        $retryAfter = $rateLimit?->waitSeconds();

        return new RateLimitedException(
            sprintf(
                'Sign.net API call %s was rate limited (HTTP 429)%s.',
                $call,
                $retryAfter === null ? '' : sprintf('; retry after %d seconds', $retryAfter),
            ),
            $retryAfter,
            429,
            $error->code,
            $requestId,
            $rateLimit,
            null,
            $error->message,
        );
    }
}
