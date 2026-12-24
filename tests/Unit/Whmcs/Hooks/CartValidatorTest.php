<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Hooks;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\VersionOneTables;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\CartValidator;
use WHMCS\Database\Capsule;

final class CartValidatorTest extends DatabaseTestCase
{
    private int $portalProductId;
    private int $addressFieldId;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        $this->portalProductId = WhmcsCatalogueSchema::insertProduct('Sign.net Starter', 'signnet');
        $this->addressFieldId = WhmcsCatalogueSchema::insertCustomField($this->portalProductId, 'Portal address');
        WhmcsCatalogueSchema::insertCustomField($this->portalProductId, 'Portal name');
    }

    #[Test]
    public function itAcceptsAnUnusedPortalAddress(): void
    {
        $errors = (new CartValidator())->validate([$this->portal('https://Sign.Acme.test/')]);

        self::assertSame([], $errors);
    }

    #[Test]
    public function itRefusesAnAddressThatIsNotAHostnameNamingTheProduct(): void
    {
        $errors = (new CartValidator())->validate([$this->portal('acme')]);

        self::assertCount(1, $errors);
        self::assertStringStartsWith('Sign.net Starter: &quot;acme&quot; is not a valid portal address', $errors[0]);
    }

    #[Test]
    public function itRefusesTheSameAddressTwiceInTheCart(): void
    {
        $errors = (new CartValidator())->validate([
            $this->portal('sign.acme.test'),
            $this->portal('SIGN.acme.test'),
            $this->portal('sign.acme.test'),
        ]);

        self::assertSame(
            ['sign.acme.test is in your cart more than once. Each portal needs its own address.'],
            $errors,
        );
    }

    #[Test]
    public function itRefusesAnAddressAnotherPortalHas(): void
    {
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: 55,
            serverId: 1,
            tenantId: 'tenant-55',
            hostname: 'sign.acme.test',
            state: ServiceLink::STATE_ACTIVE,
        ));

        $errors = (new CartValidator())->validate([$this->portal('sign.acme.test')]);

        self::assertSame(['sign.acme.test is already in use. Choose another portal address.'], $errors);
    }

    #[Test]
    public function itAcceptsAnAddressWhosePortalWasDeletedBeforeItsDomainWasConnected(): void
    {
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: 55,
            serverId: 1,
            tenantId: 'tenant-55',
            hostname: 'sign.acme.test',
            state: ServiceLink::STATE_TERMINATED,
        ));

        self::assertSame([], (new CartValidator())->validate([$this->portal('sign.acme.test')]));
    }

    #[Test]
    public function itRefusesAnAddressUnderSignNetsOwnDomainNamingTheProduct(): void
    {
        self::learnSignNetsOwnDomain();

        $errors = (new CartValidator())->validate([$this->portal('acme.sign.test'), $this->portal('sign.acme.test')]);

        self::assertSame(
            ['Sign.net Starter: Choose an address on a domain of your own, such as sign.example.com.'],
            $errors,
        );
    }

    #[Test]
    public function itChecksAnAddressBeforeTheUpgradeReachesTheTables(): void
    {
        VersionOneTables::createServiceTable();
        VersionOneTables::createTokenTable();
        Capsule::table(Schema::SERVICES)->insert(VersionOneTables::serviceRow(55, ServiceLink::STATE_ACTIVE));
        Capsule::table(Schema::TOKENS)->insert(['fingerprint' => 'a-key', 'updated_at' => 1_900_000_000]);

        $errors = (new CartValidator())->validate([
            $this->portal('portal55.acme.test'),
            $this->portal('sign.acme.test'),
        ]);

        self::assertSame(['portal55.acme.test is already in use. Choose another portal address.'], $errors);
    }

    #[Test]
    public function itIgnoresProductsOfOtherModules(): void
    {
        $hostingId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');

        $errors = (new CartValidator())->validate([['pid' => $hostingId, 'domain' => 'not a hostname']]);

        self::assertSame([], $errors);
    }

    #[Test]
    public function itUsesTheDomainOfAProductWithoutAPortalAddressField(): void
    {
        $bareId = WhmcsCatalogueSchema::insertProduct('Sign.net Basic', 'signnet');

        $errors = (new CartValidator())->validate([
            ['pid' => $bareId, 'domain' => 'docs.acme.test'],
            ['pid' => (string) $bareId, 'domain' => ''],
        ]);

        self::assertSame(['Sign.net Basic: Enter the portal address, for example sign.example.com.'], $errors);
    }

    #[Test]
    public function itReadsAFieldNamedByItsKey(): void
    {
        $keyedId = WhmcsCatalogueSchema::insertProduct('Sign.net Pro', 'signnet');
        $fieldId = WhmcsCatalogueSchema::insertCustomField($keyedId, 'portal_host|Your portal address');

        $errors = (new CartValidator())->validate([
            ['pid' => $keyedId, 'domain' => 'ignored.acme.test', 'customfields' => [$fieldId => 'bad address']],
        ]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('bad address', $errors[0]);
    }

    #[Test]
    public function itReadsTheAddressFieldGivenADisplayName(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Sign.net Pro', 'signnet');
        $fieldId = WhmcsCatalogueSchema::insertCustomField($productId, 'Portal address|Adresse du portail');

        $errors = (new CartValidator())->validate([
            ['pid' => $productId, 'domain' => 'ignored.acme.test', 'customfields' => [$fieldId => 'bad address']],
        ]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('bad address', $errors[0]);
    }

    #[Test]
    public function itQuotesOnlyWhatAnAddressCouldHold(): void
    {
        $errors = (new CartValidator())->validate([
            $this->portal('&lt;b&gt;x&lt;/b&gt;'),
            $this->portal('a&amp;b'),
        ]);

        self::assertStringStartsWith('Sign.net Starter: &quot;?b?x?/b?&quot; is not a valid', $errors[0]);
        self::assertStringStartsWith('Sign.net Starter: &quot;a?b&quot; is not a valid', $errors[1]);
    }

    #[Test]
    public function itEscapesAProductsNameWithoutEncodingItTwice(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Sign &amp; <b>Go</b>', 'signnet');

        $errors = (new CartValidator())->validate([['pid' => $productId, 'domain' => 'acme']]);

        self::assertStringStartsWith('Sign &amp; &lt;b&gt;Go&lt;/b&gt;: ', $errors[0]);
    }

    #[Test]
    public function itAcceptsACartWithNothingInIt(): void
    {
        self::assertSame([], (new CartValidator())->validate(null));
    }

    /**
     * @return array{pid: int, domain: string, customfields: array<int, string>}
     */
    private function portal(string $address): array
    {
        return ['pid' => $this->portalProductId, 'domain' => '', 'customfields' => [$this->addressFieldId => $address]];
    }
}
