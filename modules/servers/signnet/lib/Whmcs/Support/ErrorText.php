<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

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
use SignNet\ResellerApi\Exception\ValidationException;

/**
 * What to tell a WHMCS administrator when a call to Sign.net fails. The API client's messages
 * never contain the key or a token, so they are safe to show.
 */
final class ErrorText
{
    /** The plan is re-read on every run, so running again works from what the portal holds now. */
    private const RUN_AGAIN = 'Run the action again to bring the portal in line with its product.';
    private const MAX_SENTENCE_LENGTH = 300;

    public static function describe(\Throwable $error): string
    {
        $text = match (true) {
            $error instanceof AuthenticationException => self::authentication($error),
            $error instanceof ForbiddenException => self::forbidden($error),
            $error instanceof RateLimitedException => self::rateLimited($error),
            $error instanceof ValidationException => self::validation($error),
            $error instanceof NotFoundException => self::notFound($error),
            $error instanceof ConflictException => self::conflict($error),
            $error instanceof PrivateLabelGoneException => 'That portal was deleted in Sign.net.',
            $error instanceof EndpointNotAvailableException => 'This Sign.net server does not offer that '
                . 'endpoint yet; it may be older than this plugin.',
            $error instanceof TransportException => 'Could not reach Sign.net: ' . $error->getMessage(),
            $error instanceof ServerException => self::server($error),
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
        $code = strtolower($code);

        return self::describe($code === ErrorCode::PACKAGE_NOT_FOUND
            ? new NotFoundException('', null, $code)
            : new ConflictException('', null, $code));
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
            . ' Add the address this server connects from to the key\'s allowed addresses, or use a key without '
            . 'that limit.';
    }

    private static function rateLimited(RateLimitedException $error): string
    {
        if ($error->httpStatus === null) {
            return $error->getMessage();
        }
        if ($error->errorCode === ErrorCode::TOO_FREQUENT) {
            return 'Sign.net sends a person at most one set-password email every five minutes, counting the one '
                . 'sent when the portal was created. ' . ($error->retryAfterSeconds === null
                    ? 'Try again later.'
                    : sprintf('Try again in %d seconds.', $error->retryAfterSeconds));
        }

        return $error->retryAfterSeconds === null
            ? 'Sign.net is rate limiting these requests; try again shortly.'
            : sprintf('Sign.net is rate limiting these requests; try again in %d seconds.', $error->retryAfterSeconds);
    }

    private static function validation(ValidationException $error): string
    {
        return match ($error->errorCode) {
            ErrorCode::INVALID_REQUEST => 'Sign.net refused the request as invalid.' . self::inSignNetsWords($error),
            ErrorCode::OWNER_INVALID_EMAIL => 'Sign.net refused the client\'s email address for the portal owner. '
                . 'Correct it on the client\'s profile, then run Create again.',
            ErrorCode::OWNER_INVALID_NAME => 'Sign.net refused the client\'s name for the portal owner: it needs a '
                . 'first and a last name. Correct the client\'s profile, then run Create again.',
            ErrorCode::DOMAIN_INVALID => 'Sign.net refused the portal address. Use a hostname such as '
                . 'sign.example.com in the service\'s Portal address field.',
            ErrorCode::HOST_RESERVED => 'Sign.net keeps that portal address for itself. Ask the customer for '
                . 'another.',
            ErrorCode::HOST_UNDER_BASE => 'Sign.net does not give a portal an address under its own domain. Ask '
                . 'the customer for an address on a domain of their own, such as sign.example.com.',
            ErrorCode::INVALID_COLOR => 'Sign.net refused a portal colour. Check the colours in the addon\'s '
                . 'settings.',
            ErrorCode::INVALID_URL => 'Sign.net refused a portal web address. Check the portal support and '
                . 'website URLs in the addon\'s settings.',
            ErrorCode::INVALID_TARGET => 'Sign.net refused: that is not one of your live portals. It may have '
                . 'been deleted in your Sign.net console.',
            ErrorCode::EMPTY_CODE => 'Enter a code.',
            ErrorCode::EMPTY_NAME => 'Enter a name.',
            ErrorCode::DUPLICATE_ITEM => 'Each item can be listed only once.',
            ErrorCode::NO_GRANTS => 'An add-on must grant at least one item.',
            ErrorCode::INVALID_QUANTITY => 'Sign.net refused the add-on\'s quantity: it must be at least 1, '
                . 'and the add-on may grant no more than 10,000,000 of any item in all.',
            ErrorCode::CONFIRMATION_INVALID, ErrorCode::CONFIRMATION_EXPIRED => 'Sign.net did not accept the '
                . 'confirmation to go past the allowance, or it expired. Try again.',
            default => 'Sign.net refused the request (' . self::code($error) . ').' . self::inSignNetsWords($error),
        };
    }

    private static function notFound(NotFoundException $error): string
    {
        return match ($error->errorCode) {
            ErrorCode::PACKAGE_NOT_FOUND => 'The Sign.net package set on this product no longer exists.',
            ErrorCode::ADDON_NOT_FOUND => 'An add-on this product sells no longer exists in Sign.net.',
            ErrorCode::USER_NOT_FOUND => 'That portal user no longer exists.',
            ErrorCode::NOT_ASSIGNED => 'The portal holds no package.',
            default => 'Sign.net could not find it (' . self::code($error) . ').' . self::inSignNetsWords($error),
        };
    }

    private static function conflict(ConflictException $error): string
    {
        return match ($error->errorCode) {
            ErrorCode::HOST_TAKEN => 'That portal address is already in use on Sign.net.',
            ErrorCode::PRIVATE_LABEL_LIMIT_REACHED => 'Your reseller account has as many live portals as Sign.net '
                . 'allows it. Terminate portals that are no longer needed, or ask Sign.net to raise the limit, then '
                . 'run Create again.',
            ErrorCode::SUSPENDED_BY_PLATFORM => 'Sign.net suspended this portal, and only Sign.net can lift it.',
            ErrorCode::PACKAGE_INACTIVE => 'The Sign.net package set on this product is archived.',
            ErrorCode::ADDON_INACTIVE => 'An add-on this product sells is archived in Sign.net.',
            ErrorCode::CANNOT_REMOVE_OWNER => 'The portal owner cannot be removed.',
            ErrorCode::SEAT_QUOTA_REACHED => 'The portal has taken every seat its package allows. Add seats to '
                . 'its package first.',
            ErrorCode::CODE_IN_USE => 'That code is taken by one of your packages or add-ons, archived ones '
                . 'included; a code can never be reused.',
            ErrorCode::CATALOGUE_FULL => 'You have reached Sign.net\'s limit of 100 packages or 100 add-ons; '
                . 'archived ones count too.',
            ErrorCode::ADDON_IN_USE => 'This add-on has been attached to a portal, so what it grants can no '
                . 'longer change. Its price still can.',
            ErrorCode::NO_SUBSCRIPTION => 'Sign.net has not put your reseller account on a plan, so no package '
                . 'can be assigned. Contact Sign.net.',
            ErrorCode::ALREADY_ASSIGNED => 'The portal already holds a package; it may have been given one in your '
                . 'Sign.net console meanwhile. ' . self::RUN_AGAIN . ' If the answer stays the same, the package is '
                . 'from the reseller account the portal was in before, and only Sign.net can end that one.',
            ErrorCode::ALREADY_ATTACHED => 'That add-on is already attached to the portal; it may have been '
                . 'attached in your Sign.net console meanwhile. ' . self::RUN_AGAIN,
            default => 'Sign.net refused this (' . self::code($error) . ').' . self::inSignNetsWords($error),
        };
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
        $tooLong = sprintf('/^(.{%d}).{2,}$/u', self::MAX_SENTENCE_LENGTH - 1);

        return sprintf(
            ' Sign.net says: "%s"',
            preg_replace($tooLong, '$1…', strtr($sentence, ['<' => '‹', '>' => '›'])),
        );
    }

    private static function code(ApiException $error): string
    {
        return $error->errorCode ?? 'HTTP ' . ($error->httpStatus ?? '?');
    }
}
