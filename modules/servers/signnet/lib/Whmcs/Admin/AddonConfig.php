<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin;

use SignNet\Whmcs\Support\Settings;
use SignNet\Whmcs\Version;

/**
 * The addon's entry in WHMCS (System Settings > Addon Modules) and its settings form.
 */
final class AddonConfig
{
    private const URL_FIELDS = [
        'support_url' => [
            'label' => 'Portal support URL',
            'help' => 'Your own help page, which new portals link to (https://…). Left blank, they link to '
                . 'Sign.net\'s help centre or show no help link.',
        ],
        'website_url' => [
            'label' => 'Portal website URL',
            'help' => 'Your website, which new portals and their emails link to (https://…). Left blank, the emails '
                . 'link to the portal\'s own address.',
        ],
    ];

    private const COLOUR_LABELS = [
        'color_primary' => 'Primary colour',
        'color_primary_foreground' => 'Text on primary colour',
        'color_accent' => 'Accent colour',
        'color_accent_foreground' => 'Text on accent colour',
        'color_app_bar_background' => 'Top bar background',
        'color_footer_background' => 'Footer background',
    ];

    private const LOGO_FIELDS = [
        Settings::LOGOS_FROM => [
            'label' => 'New portals\' logos',
            'help' => 'The address of one of your portals, such as sign.example.com: new portals on the same server '
                . 'start with its logos; blank = Sign.net\'s own logo.',
        ],
        Settings::LOGO_UPLOAD_URL => [
            'label' => 'Logo upload address',
            'help' => 'Where logos are sent, if Sign.net gives you an address for that (https://…). It counts for '
                . 'every Sign.net server; blank = where Sign.net\'s API says, or the server\'s own address.',
        ],
    ];

    /**
     * @return array{
     *     name: string,
     *     description: string,
     *     version: string,
     *     author: string,
     *     fields: array<string, array<string, mixed>>,
     * }
     */
    public static function build(): array
    {
        return [
            'name' => 'Sign.net Reseller',
            'description' => 'Manage your Sign.net packages and add-ons, sell them as WHMCS products, and keep an eye '
                . 'on your Sign.net allowance and portals.',
            'version' => Version::PLUGIN,
            'author' => 'Sign.net',
            'fields' => [Settings::DEFAULT_SERVER => self::serverField()]
                + self::urlFields()
                + self::colourFields()
                + self::logoFields()
                + [Settings::LOW_ALLOWANCE_PERCENT => self::lowAllowanceField()],
        ];
    }

    /**
     * The name the settings form shows for a setting.
     */
    public static function label(string $setting): string
    {
        return self::URL_FIELDS[$setting]['label']
            ?? self::COLOUR_LABELS[$setting]
            ?? self::LOGO_FIELDS[$setting]['label']
            ?? $setting;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serverField(): array
    {
        return [
            'FriendlyName' => 'Sign.net server',
            'Type' => 'dropdown',
            'Options' => ['' => 'First Sign.net server'] + SignNetServers::active(),
            'Default' => '',
            'Description' => 'Which server (reseller account) the addon\'s pages use.',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function urlFields(): array
    {
        $fields = [];
        foreach (array_keys(Settings::URL_SETTINGS) as $setting) {
            $fields[$setting] = self::textField(self::label($setting), self::URL_FIELDS[$setting]['help'], '50');
        }

        return $fields;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function colourFields(): array
    {
        $fields = [];
        foreach (array_keys(Settings::COLOUR_SETTINGS) as $setting) {
            $fields[$setting] = self::textField(self::label($setting), '#rrggbb, blank = Sign.net\'s default', '10');
        }

        return $fields;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function logoFields(): array
    {
        return array_map(
            static fn (array $field): array => self::textField($field['label'], $field['help'], '50'),
            self::LOGO_FIELDS,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function lowAllowanceField(): array
    {
        return self::textField(
            'Low allowance warning (%)',
            'The dashboard warns when less than this share of an allowance item is left.',
            '5',
        ) + ['Default' => '10'];
    }

    /**
     * @return array<string, mixed>
     */
    private static function textField(string $label, string $description, string $size): array
    {
        return ['FriendlyName' => $label, 'Type' => 'text', 'Size' => $size, 'Description' => $description];
    }
}
