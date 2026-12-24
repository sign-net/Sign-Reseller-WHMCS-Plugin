<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

use Illuminate\Database\QueryException;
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
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Exception\UploadRefusedException;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\Whmcs\Support\Refusals\BrandingRefusals;
use SignNet\Whmcs\Support\Refusals\PackageRefusals;
use SignNet\Whmcs\Support\Refusals\PeopleRefusals;
use SignNet\Whmcs\Support\Refusals\PortalRefusals;

/**
 * What to tell a WHMCS administrator when a call to Sign.net, or something in WHMCS, fails. The API
 * client's messages never contain the key or a token, so they are safe to show.
 */
final class ErrorText
{
    private const REFUSALS = PortalRefusals::TEXTS + PackageRefusals::TEXTS + PeopleRefusals::TEXTS
        + BrandingRefusals::TEXTS;
    private const MAX_SENTENCE_LENGTH = 300;

    public static function describe(\Throwable $error): string
    {
        $text = match (true) {
            $error instanceof AuthenticationException => self::authentication($error),
            $error instanceof ForbiddenException => self::forbidden($error),
            $error instanceof RateLimitedException => self::rateLimited($error),
            $error instanceof ValidationException => self::validation($error),
            $error instanceof NotFoundException => self::refused($error, 'Sign.net could not find it'),
            $error instanceof ConflictException => self::refused($error, 'Sign.net refused this'),
            $error instanceof PrivateLabelGoneException => 'That portal was deleted in Sign.net.',
            $error instanceof EndpointNotAvailableException => 'This Sign.net server does not offer that '
                . 'endpoint yet; it may be older than this plugin.',
            $error instanceof TransportException => 'Could not reach Sign.net: ' . $error->getMessage(),
            $error instanceof UploadRefusedException => sprintf(
                'The file was refused before it reached Sign.net\'s API (HTTP %d), so nothing was changed. Ask '
                . 'Sign.net for a logo upload address and enter it in the addon\'s settings, or check the one there.',
                $error->httpStatus ?? 0,
            ),
            $error instanceof ServerException => self::server($error),
            // The database's own words, without the statement: it holds what was read or written, such
            // as a client's email address.
            $error instanceof QueryException => ($error->getPrevious() ?? $error)->getMessage(),
            default => $error->getMessage(),
        };
        $requestId = $error instanceof ApiException ? $error->requestId : null;

        return $requestId === null ? $text : $text . ' (request ' . $requestId . ')';
    }

    /**
     * The same for a refusal Sign.net gives as a code inside an answer that otherwise succeeded, such as a
     * portal created without its package.
     */
    public static function forCode(string $code): string
    {
        return self::describe(new ConflictException('', null, strtolower($code)));
    }

    private static function server(ServerException $error): string
    {
        $status = $error->httpStatus;
        // A success whose body could not be read: the call may well have taken effect.
        if ($status !== null && $status >= 200 && $status < 300) {
            return sprintf(
                'Sign.net answered (HTTP %d), but not in a form this plugin can read; it may be newer than this '
                . 'plugin. Check the result in your Sign.net console before trying again.',
                $status,
            );
        }

        // The plugin follows no redirects; plain http to an https-only host is the usual cause.
        if ($status !== null && $status >= 300 && $status < 400) {
            return sprintf(
                'Sign.net\'s API was asked at an address that redirects elsewhere (HTTP %d). Tick the server\'s '
                . 'Secure setting, and check that its Hostname is the Sign.net API host itself.',
                $status,
            );
        }

        // A refusal with none of Sign.net's codes is most often a web page at the wrong address.
        if ($status !== null && $status >= 400 && $status < 500 && $error->errorCode === null) {
            return sprintf(
                'Something other than Sign.net\'s API answered (HTTP %d). Check that the server\'s Hostname is the '
                . 'Sign.net API host.',
                $status,
            );
        }

        return sprintf('Sign.net could not complete the request (HTTP %s). Try again later.', $status ?? 'error');
    }

    private static function authentication(AuthenticationException $error): string
    {
        // No HTTP status: minting is paused after an earlier refusal, which the message explains.
        // The pause belongs to that key at that address, so correcting either lifts it.
        if ($error->httpStatus === null) {
            return $error->getMessage() . ' A corrected key or hostname is tried straight away.';
        }

        return 'Sign.net refused the API key. Check that the server\'s Password field holds a current '
            . 'snk_ key.';
    }

    private static function forbidden(ForbiddenException $error): string
    {
        return match ($error->errorCode) {
            ErrorCode::ACCESS_DENIED, ErrorCode::IP_NOT_ALLOWED => self::addressRefused($error),
            ErrorCode::INSUFFICIENT_SCOPE => 'The Sign.net API key lacks a scope this needs. Use a key with '
                . 'reseller:read, reseller:provision and reseller:packages.',
            ErrorCode::FORBIDDEN => 'Sign.net refused: this is not in the reseller account the server\'s API key '
                . 'belongs to. Check that the server holds the right account\'s key. If Sign.net has moved the '
                . 'portal to another account, unlink it from its service.',
            ErrorCode::SESSION_REQUIRED => 'Sign.net accepts this only from someone signed in to its reseller '
                . 'console, not from an API key.',
            default => 'Sign.net refused this (' . self::code($error) . ').' . self::inSignNetsWords($error),
        };
    }

    /**
     * A key can be limited to certain addresses. No HTTP status means minting is paused after such a refusal.
     */
    private static function addressRefused(ForbiddenException $error): string
    {
        return ($error->httpStatus === null
            ? $error->getMessage()
            : 'The Sign.net API key may only be used from certain addresses, and this WHMCS server\'s is not one of '
                . 'them.')
            . ' Use a key without that limit, or add the address this server connects from to the key\'s allowed '
            . 'addresses.';
    }

    private static function rateLimited(RateLimitedException $error): string
    {
        if ($error->httpStatus === null) {
            return $error->getMessage();
        }
        if ($error->errorCode === ErrorCode::TOO_FREQUENT) {
            return 'Sign.net limits how often a person is sent the set-password email. '
                . self::tryAgain($error->retryAfterSeconds);
        }

        return $error->retryAfterSeconds === null
            ? 'Sign.net is rate limiting these requests; try again shortly.'
            : sprintf('Sign.net is rate limiting these requests; try again in %d seconds.', $error->retryAfterSeconds);
    }

    private static function tryAgain(?int $waitSeconds): string
    {
        return match (true) {
            $waitSeconds === null => 'Try again later.',
            $waitSeconds < 120 => sprintf('Try again in %d seconds.', $waitSeconds),
            default => sprintf('Try again in %d minutes.', (int) ceil($waitSeconds / 60)),
        };
    }

    private static function validation(ValidationException $error): string
    {
        return $error->errorCode === ErrorCode::INVALID_REQUEST
            ? 'Sign.net refused the request as invalid.' . self::inSignNetsWords($error)
            : self::refused($error, 'Sign.net refused the request');
    }

    /**
     * The plugin's words for a refusal's code. For a code it has none for, $otherwise, the code and what Sign.net
     * says of it.
     */
    private static function refused(ApiException $error, string $otherwise): string
    {
        return self::REFUSALS[$error->errorCode ?? '']
            ?? $otherwise . ' (' . self::code($error) . ').' . self::inSignNetsWords($error);
    }

    /**
     * What Sign.net itself said, for a refusal the plugin has no better words for: on one line, not too long, and
     * with nothing a page could take for HTML, because WHMCS does not say whether it escapes a module's answer.
     */
    private static function inSignNetsWords(ApiException $error): string
    {
        $sentence = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $error->serverMessage ?? ''));
        if ($sentence === '') {
            return '';
        }

        return sprintf(
            ' Sign.net says: "%s"',
            Excerpt::of(strtr($sentence, ['<' => '‹', '>' => '›']), self::MAX_SENTENCE_LENGTH),
        );
    }

    private static function code(ApiException $error): string
    {
        return $error->errorCode ?? 'HTTP ' . ($error->httpStatus ?? '?');
    }
}
