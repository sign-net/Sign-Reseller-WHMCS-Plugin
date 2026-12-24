<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Support\Excerpt;
use SignNet\Whmcs\Support\Texts;

/**
 * Turns what a customer typed as their portal address into the hostname Sign.net stores, and
 * refuses what Sign.net would refuse, by the same rules Sign.net applies.
 */
final class HostnameNormalizer
{
    private const MAX_LENGTH = 253;
    private const MAX_LABEL_LENGTH = 63;
    private const LABEL = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/D';
    /** An alphabetic top-level label, which also rules out a bare IP address. */
    private const TOP_LEVEL_LABEL = '/^[a-z]{2,}$/D';
    /** Whatever neither a hostname, in any script, nor a web or email address holds. */
    private const FOREIGN_CHARACTERS = '~[^\p{L}\p{M}\p{N}.:/@_ -]+~u';
    private const MAX_QUOTED_LENGTH = 80;

    /**
     * "https://Portal.Example.com:443/login" becomes "portal.example.com"; an internationalised
     * name becomes its xn-- form.
     *
     * @param Texts $texts What to refuse it in.
     *
     * @throws InvalidOrderException
     */
    public static function normalize(string $input, Texts $texts = new Texts()): string
    {
        $host = strtolower(trim($input));
        $host = (string) preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $host);
        $host = explode('/', strtr($host, ['?' => '/', '#' => '/']), 2)[0];
        $host = (string) preg_replace('~:\d*$~', '', $host);
        $host = rtrim($host, '.');
        if ($host === '') {
            throw new InvalidOrderException($texts->get('signnet_address_missing'));
        }
        if (preg_match('/[^\x00-\x7F]/', $host) === 1) {
            $host = self::toAscii($host, $input, $texts);
        }
        if (!self::isValid($host)) {
            throw self::refusal('signnet_address_invalid', $input, $texts);
        }

        return $host;
    }

    public static function isValid(string $host): bool
    {
        if ($host === '' || strlen($host) > self::MAX_LENGTH) {
            return false;
        }
        $labels = explode('.', $host);
        if (count($labels) < 2) {
            return false;
        }
        foreach ($labels as $label) {
            if (strlen($label) > self::MAX_LABEL_LENGTH || preg_match(self::LABEL, $label) !== 1) {
                return false;
            }
        }

        return preg_match(self::TOP_LEVEL_LABEL, $labels[count($labels) - 1]) === 1;
    }

    private static function toAscii(string $host, string $input, Texts $texts): string
    {
        if (!function_exists('idn_to_ascii')) {
            throw self::refusal('signnet_address_not_ascii', $input, $texts);
        }
        $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false) {
            throw self::refusal('signnet_address_invalid', $input, $texts);
        }

        return strtolower($ascii);
    }

    /**
     * Quotes what was typed: only what an address can hold, and not too much of it.
     */
    private static function refusal(string $key, string $input, Texts $texts): InvalidOrderException
    {
        $quoted = preg_replace(self::FOREIGN_CHARACTERS, '?', trim($input)) ?? '?';

        return new InvalidOrderException(
            $texts->get($key, ['address' => Excerpt::of($quoted, self::MAX_QUOTED_LENGTH)]),
        );
    }
}
