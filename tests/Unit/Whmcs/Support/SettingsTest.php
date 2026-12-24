<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\Support\Settings;

final class SettingsTest extends DatabaseTestCase
{
    #[Test]
    public function itGivesNewPortalsOnlyTheBrandingTheResellerSet(): void
    {
        WhmcsSchema::setAddonSettings([
            'support_url' => 'https://help.reseller.test',
            'website_url' => '',
            'color_primary' => '#0055AA',
            'color_accent' => '',
        ]);

        self::assertSame(
            ['supportUrl' => 'https://help.reseller.test', 'colorPrimary' => '#0055aa'],
            Settings::load()->branding(),
        );
    }

    #[Test]
    public function itIgnoresAFeatureChoiceAnEarlierVersionSaved(): void
    {
        WhmcsSchema::setAddonSettings(['feature_sign_up_page' => 'on', 'feature_stamps' => 'off']);

        self::assertSame([], Settings::load()->branding());
    }

    #[Test]
    public function itSendsAUrlAsTheResellerTypedIt(): void
    {
        // WHMCS saves the addon's settings HTML-encoded, as it receives them.
        WhmcsSchema::setAddonSettings(['support_url' => 'https://help.reseller.test/?lang=en&amp;topic=sign']);

        self::assertSame(
            ['supportUrl' => 'https://help.reseller.test/?lang=en&topic=sign'],
            Settings::load()->branding(),
        );
    }

    #[Test]
    public function itLeavesOutAndNamesSettingsThatAreNotAUrlOrAColour(): void
    {
        WhmcsSchema::setAddonSettings([
            'support_url' => 'help.reseller.test',
            'website_url' => 'https://reseller.test/' . str_repeat('a', 500),
            'color_primary' => 'blue',
            'color_footer_background' => '#123',
        ]);
        $settings = Settings::load();

        self::assertSame(['colorFooterBackground' => '#123'], $settings->branding());
        self::assertSame(['support_url', 'website_url', 'color_primary'], $settings->invalidSettings());
    }

    #[Test]
    public function itReadsWhereNewPortalsTakeTheirLogosFrom(): void
    {
        self::assertNull(Settings::load()->logosFrom());
        self::assertSame('', Settings::load()->logoUploadUrl());
        self::assertSame([], Settings::load()->invalidSettings());

        WhmcsSchema::setAddonSettings([
            'logos_from' => 'https://Sign.Reseller.test/',
            'logo_upload_url' => 'https://files.sign.test',
        ]);
        self::assertSame('sign.reseller.test', Settings::load()->logosFrom());
        self::assertSame('https://files.sign.test', Settings::load()->logoUploadUrl());

        WhmcsSchema::setAddonSettings(['logos_from' => 'our own', 'logo_upload_url' => 'http://files.sign.test']);
        self::assertNull(Settings::load()->logosFrom());
        self::assertSame('', Settings::load()->logoUploadUrl());
        self::assertSame(['logos_from', 'logo_upload_url'], Settings::load()->invalidSettings());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function uploadAddresses(): iterable
    {
        yield 'with a slash at the end' => ['https://files.sign.test/', 'https://files.sign.test'];
        yield 'with a port' => ['https://files.sign.test:8443', 'https://files.sign.test:8443'];
        yield 'with a path' => ['https://files.sign.test/console/tenant/upload-logos', ''];
        yield 'with a query' => ['https://files.sign.test/?a=1', ''];
        yield 'with a fragment' => ['https://files.sign.test/#top', ''];
        yield 'with a user name' => ['https://user@files.sign.test', ''];
    }

    #[Test]
    #[DataProvider('uploadAddresses')]
    public function logosAreUploadedToAHostAndNothingLonger(string $typed, string $used): void
    {
        WhmcsSchema::setAddonSettings(['logo_upload_url' => $typed]);

        self::assertSame($used, Settings::load()->logoUploadUrl());
        self::assertSame($used === '' ? ['logo_upload_url'] : [], Settings::load()->invalidSettings());
    }

    #[Test]
    public function onlyAWebAddressCanBeAPortalsUrl(): void
    {
        WhmcsSchema::setAddonSettings([
            'support_url' => 'javascript://help.reseller.test/',
            'website_url' => 'ftp://reseller.test/',
        ]);

        self::assertSame(['support_url', 'website_url'], Settings::load()->invalidSettings());
    }

    #[Test]
    public function itReadsTheDefaultServerAndTheLowAllowanceThreshold(): void
    {
        self::assertNull(Settings::load()->defaultServerId());
        self::assertSame(10, Settings::load()->lowAllowancePercent());

        WhmcsSchema::setAddonSettings(['default_server' => '4', 'low_allowance_percent' => '25']);

        self::assertSame(4, Settings::load()->defaultServerId());
        self::assertSame(25, Settings::load()->lowAllowancePercent());
    }
}
