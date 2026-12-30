<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Catalogue;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Catalogue\CatalogueException;
use SignNet\Whmcs\Catalogue\ConfigOptionFactory;
use SignNet\Whmcs\Catalogue\PriceMapper;
use SignNet\Whmcs\Db\Rows;
use WHMCS\Database\Capsule;

final class ConfigOptionFactoryTest extends DatabaseTestCase
{
    private int $usdId;
    private int $starterId;
    private int $proId;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        $this->usdId = WhmcsCatalogueSchema::insertCurrency('USD', true);
        $this->starterId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->proId = WhmcsCatalogueSchema::insertProduct('Pro portal', 'signnet');
    }

    #[Test]
    public function itCreatesAQuantityOptionForTheAddonInAGroupOfItsOwn(): void
    {
        $option = (new ConfigOptionFactory())->save(self::addon(), 50, [$this->starterId]);

        $group = Rows::first(Capsule::table('tblproductconfiggroups')->where('id', $option->groupId));
        $row = Rows::first(Capsule::table('tblproductconfigoptions')->where('id', $option->optionId));
        self::assertNotNull($group);
        self::assertNotNull($row);
        self::assertSame('Sign.net add-on: 5 seats', $group['name']);
        self::assertSame(
            ['addon_SEATS5|5 seats', '4', 0, 50],
            [$row['optionname'], (string) $row['optiontype'], (int) $row['qtyminimum'], (int) $row['qtymaximum']],
        );
        self::assertSame([$this->starterId], $option->linkedProductIds);
        self::assertSame(
            (int) Capsule::table('tblproductconfigoptionssub')->where('configid', $option->optionId)->value('id'),
            $option->unitId,
        );
    }

    #[Test]
    public function itStoresTheAddonsNameHtmlEncodedAsWhmcsStoresText(): void
    {
        $addon = self::addon(['code' => 'seats5', 'name' => '<b>Seats</b> & "more" &amp;']);

        $option = (new ConfigOptionFactory())->save($addon, 50, []);

        $group = Rows::first(Capsule::table('tblproductconfiggroups')->where('id', $option->groupId));
        $row = Rows::first(Capsule::table('tblproductconfigoptions')->where('id', $option->optionId));
        $subOption = Rows::first(Capsule::table('tblproductconfigoptionssub')->where('configid', $option->optionId));
        $encoded = '&lt;b&gt;Seats&lt;/b&gt; &amp; &quot;more&quot; &amp;amp;';
        self::assertSame(
            ['Sign.net add-on: ' . $encoded, 'Sells Sign.net add-on SEATS5 by the unit.'],
            [$group['name'] ?? null, $group['description'] ?? null],
        );
        self::assertSame('addon_SEATS5|' . $encoded, $row['optionname'] ?? null);
        self::assertSame($encoded, $subOption['optionname'] ?? null);
        self::assertSame('Sign.net add-on: <b>Seats</b> & "more" &amp;', $option->groupName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codesAnOptionCannotCarry(): iterable
    {
        yield 'markup' => ['<b>SEATS</b>'];
        yield 'the separator' => ['SEATS|5'];
        yield 'a dot' => ['QA1.SEATS'];
        yield 'a space' => ['SEATS 5'];
        yield 'a letter beyond A to Z' => ['SITZPLÄTZE'];
    }

    #[Test]
    #[DataProvider('codesAnOptionCannotCarry')]
    public function itCreatesNoOptionForACodeTheModuleCouldNotReadBack(string $code): void
    {
        try {
            (new ConfigOptionFactory())->save(self::addon(['code' => $code]), 50, [$this->starterId]);
            self::fail('An option was created for a code the module cannot read back.');
        } catch (CatalogueException $refusal) {
            self::assertStringContainsString(
                'cannot be sold as a configurable option: the module only reads codes made of the letters A to Z, '
                . 'digits, hyphens and underscores.',
                $refusal->getMessage(),
            );
        }
        self::assertSame(0, Capsule::table('tblproductconfiggroups')->count());
        self::assertSame(0, Capsule::table('tblproductconfigoptions')->count());
    }

    #[Test]
    public function itStillSavesAnExistingOptionWhoseCodeItWouldNotCreate(): void
    {
        $groupId = Capsule::table('tblproductconfiggroups')->insertGetId(['name' => 'Extras', 'description' => '']);
        Capsule::table('tblproductconfigoptions')->insert([
            'gid' => $groupId,
            'optionname' => 'addon_QA1.SEATS|Extra seats',
            'optiontype' => '4',
            'qtyminimum' => 0,
            'qtymaximum' => 10,
            'order' => 0,
            'hidden' => 0,
        ]);

        $option = (new ConfigOptionFactory())->save(self::addon(['code' => 'QA1.SEATS']), 20, [$this->starterId]);

        self::assertSame([$groupId, 20, [$this->starterId]], [
            $option->groupId,
            $option->maxQuantity,
            $option->linkedProductIds,
        ]);
    }

    #[Test]
    public function itPricesOneUnitFromTheAddonInEveryCycle(): void
    {
        $option = (new ConfigOptionFactory())->save(self::addon(), 50, []);

        $subOption = Rows::first(Capsule::table('tblproductconfigoptionssub')->where('configid', $option->optionId));
        self::assertNotNull($subOption);
        $pricing = Rows::first(Capsule::table('tblpricing')->where('relid', $subOption['id']));
        self::assertNotNull($pricing);
        self::assertSame(['configoptions', $this->usdId], [$pricing['type'], (int) $pricing['currency']]);
        $columns = ['monthly', 'quarterly', 'annually', 'triennially', 'msetupfee'];
        self::assertEquals(
            [5.00, 15.00, 60.00, 180.00, 0.00],
            array_map(static fn (string $column): mixed => $pricing[$column], $columns),
        );
    }

    #[Test]
    public function itSaysWhichCurrenciesTheOptionHasNoPriceIn(): void
    {
        $euroId = WhmcsCatalogueSchema::insertCurrency('EUR');
        $poundId = WhmcsCatalogueSchema::insertCurrency('GBP');
        $factory = new ConfigOptionFactory();

        $option = $factory->save(self::addon(), 50, []);

        self::assertSame(['EUR', 'GBP'], $option->unpricedCurrencies);
        $price = Rows::first(Capsule::table('tblpricing'));
        self::assertNotNull($price);
        unset($price['id']);
        Capsule::table('tblpricing')->insert(['currency' => $euroId, 'type' => 'product'] + $price);
        self::assertSame(
            ['EUR', 'GBP'],
            $factory->find('SEATS5')?->unpricedCurrencies,
            'A product with the same id is something else.',
        );
        Capsule::table('tblpricing')->insert(['currency' => $euroId] + $price);
        Capsule::table('tblpricing')->insert(
            ['currency' => $poundId] + PriceMapper::configOptionPricing(BillingCycle::MONTHLY, 0) + $price,
        );
        self::assertSame(['GBP'], $factory->find('SEATS5')->unpricedCurrencies, 'A price of 0.00 is none.');
    }

    #[Test]
    public function itUpdatesTheOptionInsteadOfCreatingASecond(): void
    {
        $factory = new ConfigOptionFactory();
        $first = $factory->save(self::addon(), 50, [$this->starterId]);

        $second = $factory->save(self::addon(), 20, [$this->proId]);

        self::assertSame($first->optionId, $second->optionId);
        self::assertSame(20, $second->maxQuantity);
        self::assertSame([$this->proId], $second->linkedProductIds);
        self::assertSame(1, Capsule::table('tblproductconfiggroups')->count());
        self::assertSame(1, Capsule::table('tblproductconfigoptions')->count());
        self::assertSame(1, Capsule::table('tblpricing')->count());
    }

    #[Test]
    public function itLeavesLinksToProductsOfOtherModulesAlone(): void
    {
        $factory = new ConfigOptionFactory();
        $option = $factory->save(self::addon(), 50, [$this->starterId]);
        $hostingId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');
        Capsule::table('tblproductconfiglinks')->insert(['gid' => $option->groupId, 'pid' => $hostingId]);

        $saved = $factory->save(self::addon(), 50, [$hostingId]);

        self::assertSame([$hostingId], $saved->linkedProductIds);
    }

    #[Test]
    public function itOffersAnAddonOnlyOnProductsWhmcsBillsTheSameWay(): void
    {
        $lifetimeId = WhmcsCatalogueSchema::insertProduct('Lifetime portal', 'signnet', ['paytype' => 'onetime']);
        $freeId = WhmcsCatalogueSchema::insertProduct('Trial portal', 'signnet', ['paytype' => 'free']);
        $everything = [$this->starterId, $this->proId, $lifetimeId, $freeId];
        $factory = new ConfigOptionFactory();

        $recurring = $factory->save(self::addon(), 50, $everything);
        $oneTime = $factory->save(self::addon(['code' => 'SETUP', 'billingCycle' => 'OneTime']), 50, $everything);

        self::assertSame([$this->starterId, $this->proId], $recurring->linkedProductIds);
        self::assertSame([$lifetimeId], $oneTime->linkedProductIds);
    }

    #[Test]
    public function itTakesTheOptionOffAProductBilledAnotherWayOnlyWhenAsked(): void
    {
        $lifetimeId = WhmcsCatalogueSchema::insertProduct('Lifetime portal', 'signnet', ['paytype' => 'onetime']);
        $factory = new ConfigOptionFactory();
        $option = $factory->save(self::addon(), 50, [$this->starterId]);
        Capsule::table('tblproductconfiglinks')->insert(['gid' => $option->groupId, 'pid' => $lifetimeId]);

        $kept = $factory->save(self::addon(), 50, [$this->starterId, $lifetimeId]);
        $unticked = $factory->save(self::addon(), 50, [$this->starterId]);

        self::assertSame([$this->starterId, $lifetimeId], $kept->linkedProductIds);
        self::assertSame([$this->starterId], $unticked->linkedProductIds);
    }

    #[Test]
    public function itFindsAnOptionWhoseCodeWasTypedInLowerCase(): void
    {
        $groupId = Capsule::table('tblproductconfiggroups')->insertGetId([
            'name' => 'Extras &amp; more',
            'description' => '',
        ]);
        Capsule::table('tblproductconfigoptions')->insert([
            'gid' => $groupId,
            'optionname' => 'addon_seats5|Extra seats',
            'optiontype' => '4',
            'qtyminimum' => 0,
            'qtymaximum' => 10,
            'order' => 0,
            'hidden' => 0,
        ]);

        $option = (new ConfigOptionFactory())->find('SEATS5');

        self::assertNotNull($option);
        self::assertSame('Extras & more', $option->groupName, 'Read back as the administrator typed it.');
        self::assertNull((new ConfigOptionFactory())->find('SEATS50'));
    }

    #[Test]
    public function itKeepsToTheFirstOptionWhenWhmcsHasACopyOfIt(): void
    {
        $factory = new ConfigOptionFactory();
        $option = $factory->save(self::addon(), 50, []);
        $copy = Rows::first(Capsule::table('tblproductconfigoptions'));
        self::assertNotNull($copy);
        unset($copy['id']);
        Capsule::table('tblproductconfigoptions')->insert($copy);

        self::assertSame($option->optionId, $factory->find('SEATS5')?->optionId);
    }

    #[Test]
    public function itKeepsToTheFirstUnitWhenTheOptionWasGivenAnother(): void
    {
        $factory = new ConfigOptionFactory();
        $option = $factory->save(self::addon(), 50, []);
        Capsule::table('tblproductconfigoptionssub')->insert(
            ['configid' => $option->optionId, 'optionname' => 'Another unit', 'sortorder' => 0, 'hidden' => 0],
        );

        self::assertSame($option->unitId, $factory->find('SEATS5')?->unitId);
    }

    #[Test]
    public function itReadsTheLinksAndPricesOfTheOptionAskedForAlone(): void
    {
        $factory = new ConfigOptionFactory();
        $factory->save(self::addon(), 50, [$this->starterId]);
        $alone = self::queriesToFind('SEATS5');

        $factory->save(self::addon(['code' => 'DOCS100']), 50, [$this->starterId]);

        self::assertSame($alone, self::queriesToFind('SEATS5'));
    }

    #[Test]
    public function itWritesNothingForAnAddonInACurrencyWhmcsDoesNotHave(): void
    {
        try {
            (new ConfigOptionFactory())->save(self::addon(['currency' => 'EUR']), 50, [$this->starterId]);
            self::fail('An add-on priced in a currency WHMCS lacks was turned into an option.');
        } catch (CatalogueException $refusal) {
            self::assertStringContainsString('WHMCS has no EUR currency', $refusal->getMessage());
        }
        self::assertSame(0, Capsule::table('tblproductconfiggroups')->count());
        self::assertSame(0, Capsule::table('tblproductconfiglinks')->count());
    }

    private static function queriesToFind(string $addonCode): int
    {
        Capsule::connection()->flushQueryLog();
        Capsule::connection()->enableQueryLog();
        (new ConfigOptionFactory())->find($addonCode);

        return count(Capsule::connection()->getQueryLog());
    }

    /**
     * @param array<string, mixed> $summary Overrides of the add-on's catalogue row.
     */
    private static function addon(array $summary = []): Addon
    {
        $data = ApiFixtures::addon();
        $data['addon'] = $summary + (array) $data['addon'];

        return Addon::fromArray($data);
    }
}
