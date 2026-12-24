<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\AuthenticationException;
use SignNet\ResellerApi\Exception\ConflictException;
use SignNet\ResellerApi\Exception\ForbiddenException;
use SignNet\ResellerApi\Exception\NotFoundException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Exception\UploadRefusedException;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\Whmcs\Support\ErrorText;

final class ErrorTextTest extends TestCase
{
    private const ALLOW_ADDRESS = 'Use a key without that limit, or add the address this server connects from to the '
        . 'key\'s allowed addresses.';

    /**
     * @return iterable<string, array{ApiException, string}>
     */
    public static function failures(): iterable
    {
        yield 'refused key' => [
            new AuthenticationException('x', 401, 'invalid_client'),
            'Sign.net refused the API key. Check that the server\'s Password field holds a current snk_ key.',
        ];
        yield 'key paused after a refusal' => [
            new AuthenticationException('Token minting for this Sign.net API key is paused until <time>.', null),
            'Token minting for this Sign.net API key is paused until <time>. A corrected key or hostname is tried '
                . 'straight away.',
        ];
        yield 'missing scope' => [
            new ForbiddenException('x', 403, 'insufficient_scope'),
            'The Sign.net API key lacks a scope this needs. Use a key with reseller:read, reseller:provision and '
                . 'reseller:packages.',
        ];
        yield 'portal not the reseller\'s' => [
            new ForbiddenException('x', 403, 'forbidden'),
            'Sign.net refused: this is not in the reseller account the server\'s API key belongs to. Check that the '
                . 'server holds the right account\'s key. If Sign.net has moved the portal to another account, unlink '
                . 'it from its service.',
        ];
        yield 'key refused at this address' => [
            new ForbiddenException('x', 403, 'access_denied'),
            'The Sign.net API key may only be used from certain addresses, and this WHMCS server\'s is not one of '
                . 'them. ' . self::ALLOW_ADDRESS,
        ];
        yield 'token refused at this address' => [
            new ForbiddenException('x', 403, 'ip_not_allowed'),
            'The Sign.net API key may only be used from certain addresses, and this WHMCS server\'s is not one of '
                . 'them. ' . self::ALLOW_ADDRESS,
        ];
        yield 'key paused after a refusal at this address' => [
            new ForbiddenException('Token minting is paused until <time>.', null, 'access_denied'),
            'Token minting is paused until <time>. ' . self::ALLOW_ADDRESS,
        ];
        yield 'a deleted portal' => [
            new PrivateLabelGoneException('x', 404, 'account_gone'),
            'That portal was deleted in Sign.net.',
        ];
        yield 'a package of another reseller account' => [
            new NotFoundException('x', 400, 'package_not_found'),
            'The Sign.net package is not in the reseller account the server\'s API key belongs to. If a product is set '
                . 'to it, choose another in the product\'s Module Settings.',
        ];
        yield 'console session only' => [
            new ForbiddenException('x', 403, 'session_required'),
            'Sign.net accepts this only from someone signed in to its reseller console, not from an API key.',
        ];
        yield 'rate limited' => [
            new RateLimitedException('x', 30),
            'Sign.net is rate limiting these requests; try again in 30 seconds.',
        ];
        yield 'an upload turned away before Sign.net' => [
            new UploadRefusedException('x', 403),
            'The file was refused before it reached Sign.net\'s API (HTTP 403), so nothing was changed. Ask Sign.net '
                . 'for a logo upload address and enter it in the addon\'s settings, or check the one there.',
        ];
        yield 'an invite too soon, for minutes yet' => [
            new RateLimitedException('x', 287, 429, 'too_frequent'),
            'Sign.net limits how often a person is sent the set-password email. Try again in 5 minutes.',
        ];
        yield 'an invite too soon, for an hour yet' => [
            new RateLimitedException('x', 3600, 429, 'too_frequent'),
            'Sign.net limits how often a person is sent the set-password email. Try again in 60 minutes.',
        ];
        yield 'an invite too soon, for two minutes yet' => [
            new RateLimitedException('x', 120, 429, 'too_frequent'),
            'Sign.net limits how often a person is sent the set-password email. Try again in 2 minutes.',
        ];
        yield 'an invite too soon, for less than two minutes' => [
            new RateLimitedException('x', 119, 429, 'too_frequent'),
            'Sign.net limits how often a person is sent the set-password email. Try again in 119 seconds.',
        ];
        yield 'an invite too soon, with no wait given' => [
            new RateLimitedException('x', null, 429, 'too_frequent'),
            'Sign.net limits how often a person is sent the set-password email. Try again later.',
        ];
        yield 'invalid request, said neutrally' => [
            new ValidationException('x', 400, 'invalid_request'),
            'Sign.net refused the request as invalid.',
        ];
        yield 'owner email' => [
            new ValidationException('x', 400, 'owner_invalid_email'),
            'Sign.net refused the client\'s email address for the portal owner. Correct it on the client\'s '
                . 'profile, then run Create again.',
        ];
        yield 'owner name' => [
            new ValidationException('x', 400, 'owner_invalid_name'),
            'Sign.net refused the client\'s name for the portal owner: it needs a first and a last name. Correct '
                . 'the client\'s profile, then run Create again.',
        ];
        yield 'portal address' => [
            new ValidationException('x', 400, 'domain_invalid'),
            'Sign.net refused the portal address. Use a hostname such as sign.example.com in the service\'s Portal '
                . 'address field.',
        ];
        yield 'reserved address' => [
            new ValidationException('x', 400, 'host_reserved'),
            'Sign.net keeps that portal address for itself. Ask the customer for another.',
        ];
        yield 'address under Sign.net\'s own domain' => [
            new ValidationException('x', 400, 'host_under_base'),
            'Sign.net does not give a portal an address under its own domain. Ask the customer for an address on a '
                . 'domain of their own, such as sign.example.com.',
        ];
        yield 'portal colour' => [
            new ValidationException('x', 400, 'invalid_color'),
            'Sign.net refused a portal colour. Enter it in hex, such as #1976d2; a new portal takes its colours '
                . 'from the addon\'s settings.',
        ];
        yield 'portal web address' => [
            new ValidationException('x', 400, 'invalid_url'),
            'Sign.net refused a web address. Enter it in full, such as https://help.example.com; a new portal takes '
                . 'its web addresses from the addon\'s settings.',
        ];
        yield 'a portal, named by its address, that is not the reseller\'s' => [
            new NotFoundException('x', 400, 'unauthorized'),
            'Sign.net refused: that is not one of your live portals. It may have been deleted in your Sign.net '
                . 'console.',
        ];
        yield 'an administrator Sign.net does not remove' => [
            new ConflictException('x', 400, 'cannot_remove_owner'),
            'Sign.net does not remove a portal\'s owner or another of its administrators.',
        ];
        yield 'not a live portal' => [
            new ValidationException('x', 400, 'invalid_target'),
            'Sign.net refused: that is not one of your live portals. It may have been deleted in your Sign.net '
                . 'console.',
        ];
        yield 'add-on quantity' => [
            new ValidationException('x', 400, 'invalid_quantity'),
            'Sign.net refused the add-on\'s quantity: it must be at least 1, and the add-on may grant no more '
                . 'than 10,000,000 of any item in all.',
        ];
        yield 'package already held' => [
            new ConflictException('x', 400, 'already_assigned'),
            'The portal already holds a package; it may have been given one in your Sign.net console '
                . 'meanwhile. Run the action again to bring the portal in line with its product. If the answer stays '
                . 'the same, the package is from the reseller account the portal was in before, and only Sign.net can '
                . 'end that one.',
        ];
        yield 'add-on already attached' => [
            new ConflictException('x', 400, 'already_attached'),
            'That add-on is already attached to the portal; it may have been attached in your Sign.net console '
                . 'meanwhile. Run the action again to bring the portal in line with its product.',
        ];
        yield 'taken address' => [
            new ConflictException('x', 400, 'host_taken'),
            'That portal address is already in use on Sign.net.',
        ];
        yield 'as many portals as Sign.net allows' => [
            new ConflictException('x', 400, 'private_label_limit_reached'),
            'Your reseller account has as many live portals as Sign.net allows it. Terminate portals that are no '
                . 'longer needed, or ask Sign.net to raise the limit, then run Create again.',
        ];
        yield 'seats used up' => [
            new ConflictException('x', 400, 'seat_quota_reached'),
            'The portal has taken every seat its package allows. Give it more seats first, with an add-on or a '
                . 'larger package.',
        ];
        yield 'nothing assigned' => [
            new NotFoundException('x', 400, 'not_assigned'),
            'The portal holds no package.',
        ];
        yield 'code taken' => [
            new ConflictException('x', 400, 'code_in_use'),
            'That code is taken by one of your packages or add-ons, archived ones included; a code can never be '
                . 'reused.',
        ];
        yield 'catalogue full' => [
            new ConflictException('x', 400, 'catalogue_full'),
            'You have reached Sign.net\'s limit of 100 packages or 100 add-ons; archived ones count too.',
        ];
        yield 'grants locked' => [
            new ConflictException('x', 400, 'addon_in_use'),
            'This add-on has been attached to a portal, so what it grants can no longer change. Its price still can.',
        ];
        yield 'an answer the plugin cannot read' => [
            new ServerException('x', 200),
            'Sign.net answered (HTTP 200), but not in a form this plugin can read; it may be newer than this '
                . 'plugin. Check the result in your Sign.net console before trying again.',
        ];
        yield 'a page that is not Sign.net\'s API' => [
            new ServerException('x', 404),
            'Something other than Sign.net\'s API answered (HTTP 404). Check that the server\'s Hostname is the '
                . 'Sign.net API host.',
        ];
        yield 'a redirect' => [
            new ServerException('x', 301),
            'Sign.net\'s API was asked at an address that redirects elsewhere (HTTP 301). Tick the server\'s Secure '
                . 'setting, and check that its Hostname is the Sign.net API host itself.',
        ];
        yield 'a server error' => [
            new ServerException('x', 503),
            'Sign.net could not complete the request (HTTP 503). Try again later.',
        ];
        yield 'unknown validation code' => [
            new ValidationException('x', 400, 'something_new'),
            'Sign.net refused the request (something_new).',
        ];
    }

    #[Test]
    #[DataProvider('failures')]
    public function itTellsTheAdministratorWhatWentWrong(ApiException $failure, string $message): void
    {
        self::assertSame($message, ErrorText::describe($failure));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusalsOfWhatThePluginAsks(): iterable
    {
        $codes = [
            // Making, holding and deleting a portal.
            'OWNER_INVALID_EMAIL', 'OWNER_INVALID_NAME', 'DOMAIN_INVALID', 'HOST_RESERVED', 'HOST_UNDER_BASE',
            'HOST_TAKEN', 'PRIVATE_LABEL_LIMIT_REACHED', 'INVALID_COLOR', 'INVALID_URL', 'INVALID_TARGET',
            'SUSPENDED_BY_PLATFORM', 'NOT_A_PRIVATE_LABEL',
            // Packages and add-ons.
            'EMPTY_CODE', 'EMPTY_NAME', 'DUPLICATE_ITEM', 'NO_GRANTS', 'CODE_IN_USE', 'CATALOGUE_FULL',
            'ADDON_IN_USE', 'PACKAGE_NOT_FOUND', 'ADDON_NOT_FOUND', 'PACKAGE_INACTIVE', 'ADDON_INACTIVE',
            'NO_SUBSCRIPTION', 'NOT_ASSIGNED', 'ALREADY_ASSIGNED', 'ALREADY_ATTACHED', 'INVALID_QUANTITY',
            'CONFIRMATION_INVALID', 'CONFIRMATION_EXPIRED',
            // The people on a portal.
            'UNAUTHORIZED', 'DOMAIN_NOT_FOUND', 'INVALID_EMAIL', 'INVALID_NAME', 'SEAT_QUOTA_REACHED',
            'USER_NOT_FOUND', 'CANNOT_REMOVE_OWNER',
            // Logos.
            'INVALID_IMAGE',
        ];
        foreach ($codes as $code) {
            yield $code => [$code];
        }
    }

    #[Test]
    #[DataProvider('refusalsOfWhatThePluginAsks')]
    public function itHasWordsForEveryRefusalOfWhatThePluginAsks(string $code): void
    {
        self::assertStringNotContainsStringIgnoringCase($code, ErrorText::forCode($code));
    }

    /**
     * @return iterable<string, array{ApiException, string}>
     */
    public static function refusalsSignNetExplainsItself(): iterable
    {
        yield 'an invalid request' => [
            new ValidationException('x', 400, 'invalid_request', serverMessage: 'Its own words.'),
            'Sign.net refused the request as invalid. Sign.net says: "Its own words."',
        ];
        yield 'a validation code the plugin does not know' => [
            new ValidationException('x', 400, 'something_new', serverMessage: 'Its own words.'),
            'Sign.net refused the request (something_new). Sign.net says: "Its own words."',
        ];
        yield 'a conflict the plugin does not know' => [
            new ConflictException('x', 409, 'something_new', serverMessage: 'Its own words.'),
            'Sign.net refused this (something_new). Sign.net says: "Its own words."',
        ];
        yield 'a refusal of access the plugin does not know' => [
            new ForbiddenException('x', 403, 'something_new', serverMessage: 'Its own words.'),
            'Sign.net refused this (something_new). Sign.net says: "Its own words."',
        ];
        yield 'a missing thing the plugin does not know' => [
            new NotFoundException('x', 404, 'something_new', serverMessage: 'Its own words.'),
            'Sign.net could not find it (something_new). Sign.net says: "Its own words."',
        ];
        yield 'a refusal the plugin has better words for' => [
            new ConflictException('x', 400, 'host_taken', serverMessage: 'Its own words.'),
            'That portal address is already in use on Sign.net.',
        ];
        yield 'a failure of Sign.net itself' => [
            new ServerException('x', 500, 'internal_server_error', serverMessage: 'Its own words.'),
            'Sign.net could not complete the request (HTTP 500). Try again later.',
        ];
    }

    #[Test]
    #[DataProvider('refusalsSignNetExplainsItself')]
    public function itAddsWhatSignNetSaysOnlyWhereThePluginHasNoBetterWords(ApiException $refusal, string $text): void
    {
        self::assertSame($text, ErrorText::describe($refusal));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sentences(): iterable
    {
        yield 'its line breaks and control characters' => [
            "Two\r\n\t lines\x07 and\u{202E}\u{A0} more.\n",
            'Two lines and more.',
        ];
        yield 'what a page could take for HTML' => [
            'No <script>alert(1)</script> & "quotes".',
            'No ‹script›alert(1)‹/script› & "quotes".',
        ];
        yield 'a sentence of 300 characters' => [str_repeat('é', 300), str_repeat('é', 300)];
        yield 'a longer one' => [str_repeat('é', 301), str_repeat('é', 299) . '…'];
    }

    #[Test]
    #[DataProvider('sentences')]
    public function itMakesWhatSignNetSaysFitToShow(string $sentence, string $shown): void
    {
        $refusal = new ValidationException('x', 400, 'invalid_request', serverMessage: $sentence);

        self::assertSame(
            'Sign.net refused the request as invalid. Sign.net says: "' . $shown . '"',
            ErrorText::describe($refusal),
        );
    }

    #[Test]
    public function itNamesTheRequestAsTheModuleLogDoes(): void
    {
        $failure = new TransportException('Connection timed out', true, 'req-42');

        self::assertSame(
            'Could not reach Sign.net: Connection timed out (request req-42)',
            ErrorText::describe($failure),
        );
    }

    #[Test]
    public function aDatabaseFailureIsToldWithoutTheStatementAndWhatItHeld(): void
    {
        $failure = new QueryException(
            'default',
            'insert into `mod_signnet_services` (`owner_email`) values (?)',
            ['owner@acme.test'],
            new \PDOException('SQLSTATE[HY000]: General error: 1021 Disk full'),
        );

        self::assertSame('SQLSTATE[HY000]: General error: 1021 Disk full', ErrorText::describe($failure));
    }
}
