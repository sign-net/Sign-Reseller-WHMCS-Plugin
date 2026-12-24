<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Module\ServerModule;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\OrderDetails;
use SignNet\Whmcs\Provisioning\ProductSettings;

final class OrderDetailsTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function params(array $overrides = []): array
    {
        return array_replace([
            'domain' => '',
            'customfields' => ['Portal address' => 'https://Sign.Acme.test/', 'Portal name' => ' Acme Sign '],
            'configoptions' => [],
            'clientsdetails' => [
                'firstname' => 'Ada',
                'lastname' => 'Lovelace',
                'email' => 'ada@acme.test',
                'companyname' => 'Acme Ltd',
            ],
        ], $overrides);
    }

    #[Test]
    public function itReadsThePortalFromTheOrdersCustomFields(): void
    {
        $order = OrderDetails::fromParams(self::params());

        self::assertSame('sign.acme.test', $order->hostname);
        self::assertSame('Acme Sign', $order->portalName);
        self::assertSame('ada@acme.test', $order->ownerEmail);
        self::assertSame('Ada', $order->ownerFirstName);
        self::assertSame('Lovelace', $order->ownerLastName);
    }

    #[Test]
    public function itFallsBackToTheDomainAndTheCompanyName(): void
    {
        $order = OrderDetails::fromParams(self::params(['customfields' => [], 'domain' => 'esign.acme.test']));

        self::assertSame('esign.acme.test', $order->hostname);
        self::assertSame('Acme Ltd', $order->portalName);
    }

    #[Test]
    public function itAcceptsTheShortFieldNames(): void
    {
        $order = OrderDetails::fromParams(self::params([
            'customfields' => ['portal_host' => 'docs.acme.test', 'portal_name' => 'Docs'],
        ]));

        self::assertSame('docs.acme.test', $order->hostname);
        self::assertSame('Docs', $order->portalName);
    }

    #[Test]
    public function itFindsTheFieldsUnderATranslatedName(): void
    {
        $order = OrderDetails::fromParams(self::params(['customfields' => [
            'Portal address|Adresse du portail' => 'sign.acme.test',
            'Portal name | Nom du portail' => 'Acme Sign',
        ]]));

        self::assertSame('sign.acme.test', $order->hostname);
        self::assertSame('Acme Sign', $order->portalName);
    }

    #[Test]
    public function ofTwoFieldsWithOneNameItReadsTheFirstFilledIn(): void
    {
        $order = OrderDetails::fromParams(self::params(['customfields' => [
            'Portal address|Adresse du portail' => '',
            'Portal address' => 'sign.acme.test',
            'Portal address | Adresse' => 'other.acme.test',
        ]]));

        self::assertSame('sign.acme.test', $order->hostname, 'Checkout checked this one.');
    }

    #[Test]
    public function itUsesTheClientsNameWithoutACompany(): void
    {
        $params = self::params(['customfields' => ['Portal address' => 'sign.acme.test']]);
        $params['clientsdetails']['companyname'] = '';

        self::assertSame('Ada Lovelace', OrderDetails::fromParams($params)->portalName);
    }

    #[Test]
    public function itDecodesWhatWhmcsStoredHtmlEncoded(): void
    {
        $params = self::params(['customfields' => [
            'Portal address' => 'sign.acme.test',
            'Portal name' => 'Tom &amp; Jerry',
        ]]);
        $params['clientsdetails']['lastname'] = 'O&#039;Brien';

        $order = OrderDetails::fromParams($params);

        self::assertSame('Tom & Jerry', $order->portalName);
        self::assertSame("O'Brien", $order->ownerLastName);
    }

    #[Test]
    public function itCapsOwnerNamesAtWhatSignNetAccepts(): void
    {
        $params = self::params();
        $params['clientsdetails']['firstname'] = str_repeat('é', 60);
        $params['clientsdetails']['lastname'] = str_repeat("\u{20000}", 30);

        $order = OrderDetails::fromParams($params);

        self::assertSame(str_repeat('é', 50), $order->ownerFirstName);
        self::assertSame(str_repeat("\u{20000}", 25), $order->ownerLastName, 'Sign.net counts these twice.');
    }

    #[Test]
    public function itCapsThePortalNameAtWhatSignNetStores(): void
    {
        $order = OrderDetails::fromParams(self::params(['customfields' => [
            'Portal address' => 'sign.acme.test',
            'Portal name' => str_repeat('n', 300),
        ]]));

        self::assertSame(str_repeat('n', 255), $order->portalName);
    }

    #[Test]
    public function itReadsAddOnQuantitiesFromTheirConfigurableOptions(): void
    {
        $quantities = OrderDetails::addonQuantitiesFrom(self::params(['configoptions' => [
            'addon_seats5' => '3',
            'addon_DOCS500|500 extra documents' => 0,
            'Support level' => 'Gold',
            '365' => 'Yes',
            'addon_bad' => '-2',
        ]]));

        self::assertSame(['SEATS5' => 3, 'DOCS500' => 0, 'BAD' => 0], $quantities);
    }

    #[Test]
    public function itRefusesAnOrderWithoutAValidOwnerEmail(): void
    {
        $params = self::params();
        $params['clientsdetails']['email'] = 'not-an-email';

        $this->expectException(InvalidOrderException::class);

        OrderDetails::fromParams($params);
    }

    #[Test]
    public function itRefusesAnOrderWithoutAPortalAddress(): void
    {
        $this->expectException(InvalidOrderException::class);

        OrderDetails::fromParams(self::params(['customfields' => [], 'domain' => '']));
    }

    #[Test]
    public function itReadsTheProductsModuleSettings(): void
    {
        $settings = ProductSettings::fromParams([
            'configoption1' => ' pkg-1 ',
            'configoption2' => 'auto',
            'configoption3' => 'never',
            'configoption4' => 'charged',
            'configoption5' => 'within_seats',
            'configoption6' => 'shown',
        ]);

        self::assertSame('pkg-1', $settings->packageId);
        self::assertTrue($settings->confirmsOverAllowance());
        self::assertSame(ProductSettings::TERMINATE_NEVER, $settings->termination);
        self::assertTrue($settings->showsUsage());
        self::assertTrue($settings->chargesExtraUse());
        self::assertTrue($settings->letsCustomersManagePeople());
        self::assertTrue($settings->keepsPeopleWithinSeats());
        self::assertTrue($settings->letsCustomersChangeBranding());

        $labels = ProductSettings::fromParams([
            'configoption2' => 'Confirm automatically',
            'configoption3' => 'Always',
            'configoption4' => 'Shown to customers',
            'configoption5' => 'Customers can add any number of people',
            'configoption6' => 'Customers can change them',
        ]);
        self::assertTrue($labels->confirmsOverAllowance());
        self::assertSame(ProductSettings::TERMINATE_ALWAYS, $labels->termination);
        self::assertSame(ProductSettings::USAGE_SHOWN, $labels->usage);
        self::assertSame(ProductSettings::PEOPLE_ANY_NUMBER, $labels->people);
        self::assertFalse($labels->keepsPeopleWithinSeats());
        self::assertTrue($labels->letsCustomersChangeBranding());

        self::assertSame([
            'configoption1' => 'pkg-1',
            'configoption2' => 'auto',
            'configoption3' => 'never',
            'configoption4' => 'charged',
            'configoption5' => 'within_seats',
            'configoption6' => 'shown',
        ], $settings->toConfigOptions());

        $defaults = ProductSettings::fromParams([]);
        self::assertNull($defaults->packageId);
        self::assertFalse($defaults->confirmsOverAllowance());
        self::assertSame(ProductSettings::TERMINATE_ON_CANCELLATION_REQUEST, $defaults->termination);
        self::assertFalse($defaults->showsUsage());
        self::assertFalse($defaults->letsCustomersManagePeople());
        self::assertFalse($defaults->letsCustomersChangeBranding());
    }

    #[Test]
    public function itReadsEveryChoiceByItsKeyAndByTheLabelAWhmcsMayStore(): void
    {
        $position = 0;
        foreach (ServerModule::configOptions() as $name => $option) {
            $setting = 'configoption' . ++$position;
            if ($option['Type'] !== 'dropdown') {
                continue;
            }
            $read = static fn (string $stored): string
                => ProductSettings::fromParams([$setting => $stored])->toConfigOptions()[$setting];
            self::assertSame($option['Default'], $read(''), $name);
            foreach ($option['Options'] as $key => $label) {
                self::assertSame($key, $read($key), $name);
                self::assertSame($key, $read($label), $name);
            }
        }
        self::assertSame(6, $position);
    }
}
