<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Hooks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\VersionOneTables;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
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
        $errors = self::validate([$this->portal('https://Sign.Acme.test/')]);

        self::assertSame([], $errors);
    }

    #[Test]
    public function itRefusesAnAddressThatIsNotAHostnameNamingTheProduct(): void
    {
        $errors = self::validate([$this->portal('acme')]);

        self::assertCount(1, $errors);
        self::assertStringStartsWith('Sign.net Starter: &#039;acme&#039; is not a valid portal address', $errors[0]);
    }

    #[Test]
    public function itRefusesTheSameAddressTwiceInTheCart(): void
    {
        $errors = self::validate([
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

        $errors = self::validate([$this->portal('sign.acme.test')]);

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

        self::assertSame([], self::validate([$this->portal('sign.acme.test')]));
    }

    #[Test]
    public function itRefusesAnAddressUnderSignNetsOwnDomainNamingTheProduct(): void
    {
        self::learnSignNetsOwnDomain();

        $errors = self::validate([$this->portal('acme.sign.test'), $this->portal('sign.acme.test')]);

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

        $errors = self::validate([
            $this->portal('portal55.acme.test'),
            $this->portal('sign.acme.test'),
        ]);

        self::assertSame(['portal55.acme.test is already in use. Choose another portal address.'], $errors);
    }

    #[Test]
    public function itIgnoresProductsOfOtherModules(): void
    {
        $hostingId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');

        $errors = self::validate([['pid' => $hostingId, 'domain' => 'not a hostname']]);

        self::assertSame([], $errors);
    }

    #[Test]
    public function itUsesTheDomainOfAProductWithoutAPortalAddressField(): void
    {
        $bareId = WhmcsCatalogueSchema::insertProduct('Sign.net Basic', 'signnet');

        $errors = self::validate([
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

        $errors = self::validate([
            ['pid' => $keyedId, 'domain' => 'ignored.acme.test', 'customfields' => [$fieldId => 'bad address']],
        ]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('bad address', $errors[0]);
    }

    #[Test]
    public function itReadsTheAddressFieldGivenADisplayName(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Sign.net Pro', 'signnet');
        $fieldId = WhmcsCatalogueSchema::insertCustomField($productId, 'Portal address | Adresse du portail');

        $errors = self::validate([
            ['pid' => $productId, 'domain' => 'ignored.acme.test', 'customfields' => [$fieldId => 'bad address']],
        ]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('bad address', $errors[0]);
    }

    #[Test]
    public function itQuotesOnlyWhatAnAddressCouldHold(): void
    {
        $errors = self::validate([
            $this->portal('&lt;b&gt;x&lt;/b&gt;'),
            $this->portal('a&amp;b'),
        ]);

        self::assertStringStartsWith('Sign.net Starter: &#039;?b?x?/b?&#039; is not a valid', $errors[0]);
        self::assertStringStartsWith('Sign.net Starter: &#039;a?b&#039; is not a valid', $errors[1]);
    }

    #[Test]
    public function itEscapesAProductsNameWithoutEncodingItTwice(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Sign &amp; <b>Go</b>', 'signnet');

        $errors = self::validate([['pid' => $productId, 'domain' => 'acme']]);

        self::assertStringStartsWith('Sign &amp; &lt;b&gt;Go&lt;/b&gt;: ', $errors[0]);
    }

    #[Test]
    public function itNamesTheProductAsTheCartDoes(): void
    {
        WhmcsFake::$productNames = [$this->portalProductId => 'Débutant &amp; Co'];
        $translated = self::validate([$this->portal('')]);

        self::assertStringStartsWith('Débutant &amp; Co: Enter the portal address', $translated[0] ?? '');
        foreach ([new \Error('No such function'), null, ''] as $noName) {
            WhmcsFake::$productNames = [$this->portalProductId => $noName];
            $stored = self::validate([$this->portal('')]);

            self::assertStringStartsWith('Sign.net Starter: Enter the portal address', $stored[0] ?? '');
        }
    }

    #[Test]
    public function itAcceptsACartWithNothingInIt(): void
    {
        self::assertSame([], self::validate(null));
    }

    /**
     * @param array<string, mixed> $checkout
     */
    #[Test]
    #[DataProvider('checkoutsWithoutAName')]
    public function itRefusesAPortalWhoseOwnerWouldHaveNoFirstOrLastName(array $checkout): void
    {
        Capsule::table('tblclients')->insert(['id' => 8, 'firstname' => 'Ada', 'lastname' => ' ']);

        $errors = self::validate([$this->portal('sign.acme.test'), $this->portal('docs.acme.test')], $checkout);

        self::assertSame(
            ['Your first and last name are both needed to set up your portal. Add them to your details, then check '
                . 'out again.'],
            $errors,
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function checkoutsWithoutAName(): iterable
    {
        yield 'a new client' => [['custtype' => 'new', 'clientId' => 0, 'firstname' => 'Ada', 'lastname' => '']];
        yield 'a new client, without the field' => [['custtype' => 'new', 'firstname' => 'Ada']];
        yield 'a client who is signed in' => [['custtype' => 'existing', 'clientId' => 8]];
    }

    /**
     * @param array<string, mixed> $checkout
     */
    #[Test]
    #[DataProvider('checkoutsToAccept')]
    public function itAcceptsAPortalWhoseOwnerIsNamedOrNotKnownYet(array $checkout): void
    {
        Capsule::table('tblclients')->insert(['id' => 7, 'firstname' => 'Ada', 'lastname' => 'Lovelace']);

        self::assertSame([], self::validate([$this->portal('sign.acme.test')], $checkout));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function checkoutsToAccept(): iterable
    {
        yield 'a new client' => [['custtype' => 'new', 'firstname' => 'Ada', 'lastname' => 'Lovelace']];
        yield 'a client who is signed in' => [['custtype' => 'existing', 'clientId' => '7']];
        yield 'a client who signs in with this checkout' => [
            ['custtype' => 'existing', 'clientId' => 0, 'loginemail' => 'ada@acme.test'],
        ];
    }

    #[Test]
    public function itAsksForNoNameWhenTheCartHoldsNoPortal(): void
    {
        $hostingId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');

        $errors = self::validate([['pid' => $hostingId]], ['custtype' => 'new', 'firstname' => 'Ada']);

        self::assertSame([], $errors);
    }

    /**
     * @param array<string, mixed> $checkout The hook's parameters: by default, those of a client who is named.
     *
     * @return list<string>
     */
    private static function validate(
        mixed $cartProducts,
        array $checkout = ['custtype' => 'new', 'firstname' => 'Ada', 'lastname' => 'Lovelace'],
    ): array {
        return (new CartValidator())->validate($cartProducts, $checkout);
    }

    /**
     * @return array{pid: int, domain: string, customfields: array<int, string>}
     */
    private function portal(string $address): array
    {
        return ['pid' => $this->portalProductId, 'domain' => '', 'customfields' => [$this->addressFieldId => $address]];
    }
}
