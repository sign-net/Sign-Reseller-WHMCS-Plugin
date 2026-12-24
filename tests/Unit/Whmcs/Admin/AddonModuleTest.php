<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Support\Settings;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * The addon's signnet_reseller_* functions, as WHMCS calls them.
 */
final class AddonModuleTest extends DatabaseTestCase
{
    private const API_KEY = 'snk_test_0123456789abcdef0123456789abcdef_S3cr3t';

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        require_once dirname(__DIR__, 4) . '/modules/addons/signnet_reseller/signnet_reseller.php';
    }

    #[Test]
    public function itDescribesItselfAndEverySettingToWhmcs(): void
    {
        $config = signnet_reseller_config();

        self::assertSame(['Sign.net Reseller', Version::PLUGIN, 'Sign.net'], [
            $config['name'],
            $config['version'],
            $config['author'],
        ]);
        self::assertIsArray($config['fields']);
        self::assertSame(
            [
                Settings::DEFAULT_SERVER,
                ...array_keys(Settings::URL_SETTINGS),
                ...array_keys(Settings::COLOUR_SETTINGS),
                Settings::LOGOS_FROM,
                Settings::LOGO_UPLOAD_URL,
                Settings::LOW_ALLOWANCE_PERCENT,
            ],
            array_keys($config['fields']),
        );
        self::assertSame('10', $config['fields'][Settings::LOW_ALLOWANCE_PERCENT]['Default']);
    }

    #[Test]
    public function itSaysWhatABlankUrlMeansForNewPortals(): void
    {
        $fields = signnet_reseller_config()['fields'];

        self::assertSame(
            'Your own help page, which new portals link to (https://…). Left blank, they link to Sign.net\'s help '
            . 'centre or show no help link.',
            $fields['support_url']['Description'],
        );
        self::assertSame(
            'Your website, which new portals and their emails link to (https://…). Left blank, the emails link to the '
            . 'portal\'s own address.',
            $fields['website_url']['Description'],
        );
    }

    #[Test]
    public function itOffersTheActiveSignNetServersAsTheDefaultServer(): void
    {
        $active = WhmcsSchema::insertServer(self::API_KEY);
        $disabled = WhmcsSchema::insertServer(self::API_KEY);
        $cpanel = WhmcsSchema::insertServer(self::API_KEY);
        Capsule::table('tblservers')->where('id', $disabled)->update(['disabled' => 1]);
        Capsule::table('tblservers')->where('id', $cpanel)->update(['type' => 'cpanel']);

        $field = signnet_reseller_config()['fields'][Settings::DEFAULT_SERVER];

        self::assertSame(['' => 'First Sign.net server', $active => 'Sign.net'], $field['Options']);
    }

    #[Test]
    public function itCreatesItsTablesAndTheWelcomeEmailOnActivationOnlyOnce(): void
    {
        foreach ([Schema::SERVICES, Schema::TOKENS, Schema::CACHE] as $table) {
            Capsule::schema()->drop($table);
        }

        $first = signnet_reseller_activate();
        $second = signnet_reseller_activate();

        self::assertSame('success', $first['status']);
        self::assertSame('success', $second['status']);
        self::assertTrue(Capsule::schema()->hasTable(Schema::SERVICES));
        self::assertTrue(Capsule::schema()->hasTable(Schema::TOKENS));
        self::assertTrue(Capsule::schema()->hasTable(Schema::CACHE));
        self::assertSame(1, Capsule::table('tblemailtemplates')->count());
    }

    #[Test]
    public function itInstallsAProductWelcomeEmailExplainingThePortal(): void
    {
        signnet_reseller_activate();

        $template = Rows::first(Capsule::table('tblemailtemplates')->where('id', EmailTemplateInstaller::findId()));
        self::assertNotNull($template);
        self::assertSame(
            ['product', 'Sign.net Portal Welcome', 'Your portal has been set up'],
            [$template['type'], $template['name'], $template['subject']],
        );
        foreach (['{$client_name}', '{$signnet_portal_url}', '{$signnet_dns_records}', '24 hours'] as $expected) {
            self::assertStringContainsString($expected, (string) $template['message']);
        }
        self::assertMatchesRegularExpression(
            '/{if \$signnet_domain_ready eq "no"}\s+<p>The portal does not open yet\./',
            (string) $template['message'],
        );
    }

    #[Test]
    public function theWelcomeEmailDoesNotNameSignNetToTheResellersCustomer(): void
    {
        signnet_reseller_activate();

        $template = Rows::first(Capsule::table('tblemailtemplates')->where('id', EmailTemplateInstaller::findId()));
        self::assertNotNull($template);
        $text = (string) preg_replace('/{[^}]*}/', '', $template['subject'] . "\n" . $template['message']);

        self::assertDoesNotMatchRegularExpression('/sign\.?net/i', $text);
    }

    #[Test]
    public function theWelcomeEmailSaysWhatTheCustomerCanDoOnceTheOwnersLinkHasExpired(): void
    {
        signnet_reseller_activate();

        $message = (string) preg_replace('/\s+/', ' ', (string) Capsule::table('tblemailtemplates')->value('message'));

        self::assertStringContainsString(
            'works for 24 hours after it was sent. If it has expired, or stops working, open the portal\'s sign-in '
                . 'page and ask for a new password there, or contact us.',
            $message,
        );
        self::assertStringNotContainsString('resent from this service', $message, 'Only an administrator can resend.');
    }

    #[Test]
    public function itUpgradesWithoutDuplicatingTheWelcomeEmail(): void
    {
        signnet_reseller_activate();
        $templateId = EmailTemplateInstaller::findId();

        signnet_reseller_upgrade();
        signnet_reseller_upgrade();

        self::assertSame(1, Capsule::table('tblemailtemplates')->count());
        self::assertSame($templateId, EmailTemplateInstaller::findId());
    }

    #[Test]
    public function itEncodesTheAddonOptionNamesAnEarlierVersionStoredWhenItUpgrades(): void
    {
        $groupId = Capsule::table('tblproductconfiggroups')->insertGetId([
            'name' => 'Sign.net add-on: Docs & <b>seats</b>',
            'description' => 'Sells Sign.net add-on DOCS by the unit.',
        ]);
        $optionId = Capsule::table('tblproductconfigoptions')->insertGetId([
            'gid' => $groupId,
            'optionname' => 'addon_DOCS|Docs & <b>seats</b>',
            'optiontype' => '4',
            'qtyminimum' => 0,
            'qtymaximum' => 100,
            'order' => 0,
            'hidden' => 0,
        ]);

        signnet_reseller_upgrade();

        self::assertSame(
            'Sign.net add-on: Docs &amp; &lt;b&gt;seats&lt;/b&gt;',
            Capsule::table('tblproductconfiggroups')->where('id', $groupId)->value('name'),
        );
        self::assertSame(
            'addon_DOCS|Docs &amp; &lt;b&gt;seats&lt;/b&gt;',
            Capsule::table('tblproductconfigoptions')->where('id', $optionId)->value('optionname'),
        );
        self::assertSame([], WhmcsFake::activityMessages());
    }

    #[Test]
    public function itReportsAnActivationItCouldNotComplete(): void
    {
        Capsule::schema()->drop('tblemailtemplates');

        $result = signnet_reseller_activate();

        self::assertSame('error', $result['status']);
        self::assertStringStartsWith('Sign.net Reseller could not set up its tables: ', $result['description']);
    }

    #[Test]
    public function itLogsAnUpgradeItCouldNotComplete(): void
    {
        Capsule::schema()->drop('tblemailtemplates');

        signnet_reseller_upgrade();

        self::assertCount(1, WhmcsFake::activityMessages());
        self::assertStringStartsWith(
            'Sign.net Reseller could not upgrade its tables: ',
            WhmcsFake::activityMessages()[0],
        );
    }

    #[Test]
    public function itKeepsItsDataWhenDeactivated(): void
    {
        $result = signnet_reseller_deactivate();

        self::assertSame('success', $result['status']);
        self::assertStringContainsString('kept', $result['description']);
        self::assertTrue(Capsule::schema()->hasTable(Schema::SERVICES));
    }
}
