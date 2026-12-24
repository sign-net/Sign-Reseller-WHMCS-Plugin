<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Internal;

use SignNet\ResellerApi\Auth\AccessToken;
use SignNet\ResellerApi\Auth\TokenProvider;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\AuthenticationException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Exception\UploadRefusedException;
use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Support\Clock;
use SignNet\ResellerApi\Support\RateLimitInfo;

/**
 * Sends reseller API calls with a bearer token. A call refused with 401 (an expired, invalid or
 * revoked token) is retried once with a replaced token: the backend refuses before any handler
 * runs, so the retry cannot repeat a side effect. For the same reason, a token that cannot be
 * had, first or as the replacement, is reported as the call never sent.
 *
 * @internal
 */
final class AuthorizedSender
{
    private const UNAUTHORIZED = 401;

    private ?RateLimitInfo $lastRateLimit = null;

    public function __construct(
        private readonly RequestFactory $requests,
        private readonly RequestSender $sender,
        private readonly TokenProvider $tokens,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @throws ApiException
     */
    public function send(
        string $method,
        string $path,
        ?array $payload,
        int $timeoutSeconds,
        bool $isReadOnly = false,
    ): Exchange {
        return $this->sendAuthorized(
            $this->requests->create($method, $path, $payload, $timeoutSeconds, $isReadOnly),
        );
    }

    /**
     * @throws ApiException
     */
    public function upload(string $path, MultipartForm $form, int $timeoutSeconds): Exchange
    {
        try {
            return $this->sendAuthorized($this->requests->upload($path, $form, $timeoutSeconds));
        } catch (ServerException $exception) {
            $status = (int) $exception->httpStatus;
            if ($exception->errorCode !== null || $status < 300 || $status >= 500) {
                throw $exception;
            }
            throw new UploadRefusedException(
                $exception->getMessage(),
                $status,
                null,
                $exception->requestId,
                $exception->rateLimit,
                $exception,
            );
        }
    }

    public function lastRateLimit(): ?RateLimitInfo
    {
        return $this->lastRateLimit;
    }

    private function sendAuthorized(Request $request): Exchange
    {
        $token = BeforeSending::run('get an access token', fn (): AccessToken => $this->tokens->token());
        try {
            return $this->sendWith($request, $token);
        } catch (AuthenticationException $exception) {
            if ($exception->httpStatus !== self::UNAUTHORIZED) {
                throw $exception;
            }
        }
        $replacement = BeforeSending::run(
            'replace the access token Sign.net refused',
            fn (): AccessToken => $this->tokens->refreshAfterRejection($token),
        );

        return $this->sendWith($request, $replacement);
    }

    private function sendWith(Request $request, AccessToken $token): Exchange
    {
        try {
            $response = $this->sender->send($request->withHeader('Authorization', 'Bearer ' . $token->token));
        } catch (ApiException $exception) {
            if (!$exception instanceof TransportException) {
                $this->lastRateLimit = $exception->rateLimit;
            }
            throw $exception;
        }
        $this->lastRateLimit = RateLimitInfo::fromHeaders($response->headers, $this->clock->now());

        return new Exchange($request, $response);
    }
}
