<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

use SignNet\ResellerApi\Model\PortalColor;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Provisioning\HostnameNormalizer;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * The Sign.net Reseller addon's settings, as saved on WHMCS's addon configuration page. WHMCS saves
 * them HTML-encoded, as it receives them, so they are decoded to what the reseller typed.
 */
final class Settings
{
    public const DEFAULT_SERVER = 'default_server';
    public const LOW_ALLOWANCE_PERCENT = 'low_allowance_percent';
    public const LOGOS_FROM = 'logos_from';
    public const LOGO_UPLOAD_URL = 'logo_upload_url';

    /** Setting name => the portal config key it fills when a portal is created. */
    public const URL_SETTINGS = [
        'support_url' => 'supportUrl',
        'website_url' => 'websiteUrl',
    ];

    public const COLOUR_SETTINGS = [
        'color_primary' => PortalColor::PRIMARY,
        'color_primary_foreground' => PortalColor::PRIMARY_TEXT,
        'color_accent' => PortalColor::ACCENT,
        'color_accent_foreground' => PortalColor::ACCENT_TEXT,
        'color_app_bar_background' => PortalColor::TOP_BAR,
        'color_footer_background' => PortalColor::FOOTER,
    ];

    private const DEFAULT_LOW_ALLOWANCE_PERCENT = 10;

    /** Sign.net's limit on a portal's support and website URLs, in characters. */
    private const MAX_URL_LENGTH = 500;

    /**
     * @param array<string, string> $values
     */
    public function __construct(private readonly array $values)
    {
    }

    public static function load(): self
    {
        $values = [];
        foreach (Rows::all(Capsule::table('tbladdonmodules')->where('module', Version::ADDON)) as $row) {
            $values[(string) $row['setting']] = htmlspecialchars_decode((string) $row['value'], ENT_QUOTES);
        }

        return new self($values);
    }

    /**
     * Whether the addon has been activated, from when WHMCS holds settings for it.
     */
    public function isAddonActivated(): bool
    {
        return $this->values !== [];
    }

    public function defaultServerId(): ?int
    {
        $serverId = (int) $this->value(self::DEFAULT_SERVER);

        return $serverId > 0 ? $serverId : null;
    }

    /**
     * Below this share of an item's allowance left, the dashboard warns.
     */
    public function lowAllowancePercent(): int
    {
        $value = $this->value(self::LOW_ALLOWANCE_PERCENT);
        if ($value === '' || !ctype_digit($value)) {
            return self::DEFAULT_LOW_ALLOWANCE_PERCENT;
        }

        return min(100, (int) $value);
    }

    /**
     * The address of the portal whose logos new portals start with; null when the reseller named none, or no valid
     * one.
     */
    public function logosFrom(): ?string
    {
        try {
            return HostnameNormalizer::normalize($this->value(self::LOGOS_FROM));
        } catch (InvalidOrderException) {
            return null;
        }
    }

    /**
     * Where logos are uploaded; blank for the API's own address.
     */
    public function logoUploadUrl(): string
    {
        $url = rtrim($this->value(self::LOGO_UPLOAD_URL), '/');

        return self::isWebUrl($url) && preg_match('~^https://[^/?#@]+$~iD', $url) === 1 ? $url : '';
    }

    /**
     * The portal config a new portal starts with: only what the reseller set, so everything
     * else keeps Sign.net's defaults. Settings that are not a valid URL or colour are left out
     * (invalidSettings() names them) rather than failing every order.
     *
     * @return array<string, string>
     */
    public function branding(): array
    {
        $branding = [];
        foreach (self::URL_SETTINGS as $setting => $key) {
            $url = $this->value($setting);
            if ($url !== '' && self::isWebUrl($url)) {
                $branding[$key] = $url;
            }
        }
        foreach (self::COLOUR_SETTINGS as $setting => $key) {
            $colour = $this->value($setting);
            if (PortalColor::isHex($colour)) {
                $branding[$key] = strtolower($colour);
            }
        }

        return $branding;
    }

    /**
     * The settings that are ignored, because their value is not an address or a colour.
     *
     * @return list<string>
     */
    public function invalidSettings(): array
    {
        $invalid = [];
        foreach (array_keys(self::URL_SETTINGS) as $setting) {
            $url = $this->value($setting);
            if ($url !== '' && !self::isWebUrl($url)) {
                $invalid[] = $setting;
            }
        }
        foreach (array_keys(self::COLOUR_SETTINGS) as $setting) {
            $colour = $this->value($setting);
            if ($colour !== '' && !PortalColor::isHex($colour)) {
                $invalid[] = $setting;
            }
        }
        if ($this->value(self::LOGOS_FROM) !== '' && $this->logosFrom() === null) {
            $invalid[] = self::LOGOS_FROM;
        }
        if ($this->value(self::LOGO_UPLOAD_URL) !== '' && $this->logoUploadUrl() === '') {
            $invalid[] = self::LOGO_UPLOAD_URL;
        }

        return $invalid;
    }

    private function value(string $setting): string
    {
        return trim($this->values[$setting] ?? '');
    }

    private static function isWebUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && ($scheme === 'https' || $scheme === 'http')
            && strlen($url) <= self::MAX_URL_LENGTH;
    }
}
