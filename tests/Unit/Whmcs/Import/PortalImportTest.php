<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\Addon;
use SignNet\Tests\Support\PortalImportTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Catalogue\ConfigOptionFactory;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\PortalImport;
use WHMCS\Database\Capsule;

/**
 * Turning a portal into a service, on a WHMCS whose API reads and writes the test database.
 */
final class PortalImportTest extends PortalImportTestCase
{
    #[Test]
    public function itTurnsThePortalIntoAnActiveServiceOfTheClient(): void
    {
        $this->queuePortal(['assignment' => R::assignment()['assignment']]);

        $imported = $this->import();

        $service = Rows::first(Capsule::table('tblhosting')->where('id', $imported->serviceId)) ?? [];
        self::assertSame(
            [
                'userid' => self::CLIENT_ID,
                'packageid' => $this->productId,
                'server' => $this->serverId,
                'domain' => R::HOST,
                'username' => R::TENANT_ID,
                'domainstatus' => 'Active',
                'billingcycle' => 'Monthly',
                'paymentmethod' => 'banktransfer',
                'nextduedate' => $this->dueDate,
                'nextinvoicedate' => $this->dueDate,
            ],
            array_intersect_key($service, array_flip([
                'userid', 'packageid', 'server', 'domain', 'username', 'domainstatus', 'billingcycle', 'paymentmethod',
                'nextduedate', 'nextinvoicedate',
            ])),
        );
        $link = (new ServiceRepository())->findByTenant(R::TENANT_ID);
        self::assertSame($imported->serviceId, $link?->serviceId);
        self::assertSame(ServiceLink::PACKAGE_ASSIGNED, $link->packageState);
        self::assertNull($link->lastError);
        self::assertTrue($imported->portalHoldsWhatItSells);
        self::assertSame([$imported->orderId => 'Active'], $this->whmcs->orders);
        self::assertSame('49.00', $imported->terms?->amount);
        self::assertTrue($imported->terms->areThoseOf($this->order()));
        self::assertArrayNotHasKey('autorecalc', self::valuesOf('UpdateClientProduct')[0], 'There is nothing to add.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, 1?: string}> What became of the service the portal was
     *     linked to (null when it was deleted), and the link's state.
     */
    public static function servicesThatLetGoOfThePortal(): iterable
    {
        yield 'deleted' => [null];
        yield 'deleted, and its id given to web hosting' => [
            ['orderid' => 900, 'domainstatus' => 'Active', 'username' => 'shop', 'domain' => 'shop.test'],
        ];
        yield 'moved to web hosting, and cancelled' => [['domainstatus' => 'Cancelled']];
        yield 'terminated, with the portal recorded as deleted' => [
            ['domainstatus' => 'Terminated'], ServiceLink::STATE_TERMINATED,
        ];
    }

    /**
     * @param array<string, mixed>|null $service
     */
    #[Test]
    #[DataProvider('servicesThatLetGoOfThePortal')]
    public function itTakesThePortalFromAServiceThatDoesNotHoldItAnyMore(
        ?array $service,
        string $state = ServiceLink::STATE_ACTIVE,
    ): void {
        $this->insertService();
        $this->linkPortal($state);
        $hosting = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');
        $service === null
            ? Capsule::table('tblhosting')->delete()
            : Capsule::table('tblhosting')->update($service + ['packageid' => $hosting]);
        $this->queuePortal();

        $serviceId = $this->import()->serviceId;

        $links = new ServiceRepository();
        self::assertSame($serviceId, $links->findByTenant(R::TENANT_ID)?->serviceId);
        self::assertSame(ServiceLink::STATE_UNLINKED, $links->find(self::SERVICE_ID)?->state);
    }

    #[Test]
    public function itAsksWhmcsForNoInvoiceNoEmailAndNoCreate(): void
    {
        $this->queuePortal();

        $this->import();

        $placed = self::valuesOf('AddOrder')[0];
        self::assertSame(
            ['noinvoice' => true, 'noinvoiceemail' => true, 'noemail' => true],
            array_filter($placed, static fn (string $name): bool => str_starts_with($name, 'no'), ARRAY_FILTER_USE_KEY),
        );
        self::assertSame(
            [['orderid' => 500, 'autosetup' => false, 'sendemail' => false]],
            self::valuesOf('AcceptOrder'),
        );
        self::assertNotContains('ModuleCreate', array_column(WhmcsFake::$apiCalls, 'command'));
    }

    #[Test]
    public function itChangesNothingInSignNet(): void
    {
        $this->queuePortal();

        $this->import();

        self::assertSame(
            [...self::FIRST_CALLS, 'GET ' . R::LABEL, 'GET ' . R::LABELS, 'GET ' . R::LABEL],
            $this->calls(),
        );
    }

    #[Test]
    public function theCheckoutRulesStandAsideWhileTheOrderIsPlaced(): void
    {
        $isRunning = false;
        $this->whmcs->whileOrdering = static function () use (&$isRunning): void {
            $isRunning = PortalImport::isRunning();
        };
        $this->queuePortal();

        $this->import();

        self::assertTrue($isRunning);
        self::assertFalse(PortalImport::isRunning());
    }

    #[Test]
    public function closingThePageDoesNotStopIt(): void
    {
        $before = ignore_user_abort(false);
        $this->queuePortal();

        try {
            $this->import();

            self::assertSame(1, ignore_user_abort());
        } finally {
            ignore_user_abort($before === 1);
        }
    }

    #[Test]
    public function aCreateWhmcsRunsAllTheSameChangesNothing(): void
    {
        $accept = WhmcsFake::$apiHandlers['AcceptOrder'];
        $runModule = WhmcsFake::$apiHandlers['ModuleCustom'];
        WhmcsFake::$apiHandlers['AcceptOrder'] = static function (array $order) use ($accept, $runModule): array {
            $serviceId = Capsule::table('tblhosting')->where('orderid', $order['orderid'])->value('id');
            $created = $runModule(['serviceid' => $serviceId, 'func_name' => 'CreateAccount']);

            return $created['result'] === 'success' ? $accept($order) : $created;
        };
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame(
            [...self::FIRST_CALLS, 'GET ' . R::LABEL, 'GET ' . R::LABELS, 'GET ' . R::LABEL],
            $this->calls(),
        );
        self::assertSame($imported->serviceId, (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId);
        self::assertSame([], (new AttentionList())->build([], []));
    }

    #[Test]
    public function anOrderAHookOfTheResellersAcceptedIsAccepted(): void
    {
        $order = WhmcsFake::$apiHandlers['AddOrder'];
        WhmcsFake::$apiHandlers['AddOrder'] = function (array $values) use ($order): array {
            $answer = $order($values);
            $this->whmcs->orders[$answer['orderid']] = 'Active';

            return $answer;
        };
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame($imported->serviceId, (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId);
    }

    #[Test]
    public function itSetsTheDueDateAgainOnceTheOrderIsAccepted(): void
    {
        $this->whmcs->acceptingResetsDates = true;
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame($this->dueDate, $imported->terms?->nextDueDate);
        self::assertSame(
            $this->dueDate,
            Capsule::table('tblhosting')->where('id', $imported->serviceId)->value('nextinvoicedate'),
        );
    }

    #[Test]
    public function itPutsTheAddonsThePortalHoldsOnTheServiceAtTheirPrice(): void
    {
        // Keeps the option's id apart from the id of its unit, which is the one WHMCS prices by.
        Capsule::table('tblproductconfigoptionssub')->insert(
            ['configid' => 999, 'optionname' => 'Of another option', 'sortorder' => 0, 'hidden' => 0],
        );
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 50, [$this->productId]);
        $option = (new ConfigOptionFactory())->all()['SEATS5'];
        $this->queuePortal();

        $imported = $this->import();

        self::assertNotSame($option->optionId, $option->unitId);
        self::assertSame(
            [$option->optionId => ['optionid' => $option->unitId, 'qty' => 2]],
            unserialize((string) base64_decode(self::valuesOf('UpdateClientProduct')[0]['configoptions'], true)),
        );
        self::assertTrue($imported->portalHoldsWhatItSells, 'Two units of SEATS5, as the portal holds.');
        self::assertGreaterThan(49.0, (float) $imported->terms?->amount);
        self::assertSame([], $imported->unbilledAddons);
    }

    #[Test]
    public function anAddonKeptInPartsIsOneQuantityWhateverTheCaseOfItsCode(): void
    {
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 50, [$this->productId]);
        $portal = self::portal();
        $addon = $portal['assignment']['addons'][0];
        $portal['assignment']['addons'] = [
            ['code' => 'seats5', 'subscriptionAddonId' => 'sa-1', 'quantity' => 2] + $addon,
            ['code' => 'SEATS5', 'subscriptionAddonId' => 'sa-2', 'quantity' => 1] + $addon,
        ];
        $this->queuePortal(['assignment' => $portal['assignment']]);

        $imported = $this->import();

        self::assertSame([3], array_values($this->whmcs->quantities[$imported->serviceId]));
        self::assertSame([], $imported->unbilledAddons);
    }

    #[Test]
    public function itNamesTheAddonsThePortalHoldsThatTheProductDoesNotSell(): void
    {
        $otherId = WhmcsCatalogueSchema::insertProduct('Other portal', 'signnet', ['configoption1' => 'pkg-1']);
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 50, [$otherId]);
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame('SEATS5 × 2', CatalogueLabels::addons($imported->unbilledAddons));
        self::assertSame([], $this->whmcs->quantities);
        self::assertSame('49.00', $imported->terms?->amount);
    }

    #[Test]
    public function itNamesTheAddonsThatHaveNoPriceInTheClientsCurrency(): void
    {
        $euros = WhmcsCatalogueSchema::insertCurrency('EUR');
        WhmcsCatalogueSchema::insertPrice('product', $this->productId, $euros, ['monthly' => '45.00']);
        Capsule::table('tblclients')->update(['currency' => $euros]);
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 50, [$this->productId]);
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame('SEATS5 × 2', CatalogueLabels::addons($imported->unbilledAddons));
        self::assertSame([2], array_values($this->whmcs->quantities[$imported->serviceId]));
    }

    #[Test]
    public function itNamesTheAddonsThatHaveNoPriceInTheBillingCycle(): void
    {
        Capsule::table('tblpricing')->update(['annually' => '490.00']);
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 50, [$this->productId]);
        Capsule::table('tblpricing')->where('type', 'configoptions')->update(['annually' => '0.00']);
        $this->queuePortal();

        $imported = $this->import($this->order('annually'));

        self::assertSame('490.00', $imported->terms?->amount);
        self::assertSame('SEATS5 × 2', CatalogueLabels::addons($imported->unbilledAddons));
    }

    #[Test]
    public function aFreeServiceIsNotSaidToMissThePriceOfItsAddons(): void
    {
        Capsule::table('tblproducts')->where('id', $this->productId)->update(['paytype' => 'free']);
        $this->queuePortal();

        self::assertSame([], $this->import($this->order('free', null))->unbilledAddons);
    }

    #[Test]
    public function itFillsInThePortalAddressAsAnOrderDoes(): void
    {
        $fieldId = WhmcsCatalogueSchema::insertCustomField($this->productId, 'Portal address');
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame(
            [['fieldid' => $fieldId, 'relid' => $imported->serviceId, 'value' => R::HOST]],
            Rows::all(Capsule::table('tblcustomfieldsvalues')->select('fieldid', 'relid', 'value')),
        );
    }

    #[Test]
    public function aFreeProductHasNoDueDate(): void
    {
        Capsule::table('tblproducts')->where('id', $this->productId)->update(['paytype' => 'free']);
        $this->queuePortal();

        $imported = $this->import($this->order('free', null));

        self::assertArrayNotHasKey('billingcycle', self::valuesOf('AddOrder')[0]);
        self::assertArrayNotHasKey('nextduedate', self::valuesOf('UpdateClientProduct')[0]);
        self::assertTrue($imported->terms?->areThoseOf($this->order('free', null)));
    }

    #[Test]
    public function itSaysWhenWhmcsPutTheServiceOnAnotherCycle(): void
    {
        $this->whmcs->cycleInstead = 'Annually';
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame('Annually', $imported->terms?->cycle);
        self::assertFalse($imported->terms->areThoseOf($this->order()));
    }

    /**
     * @return iterable<string, array{\Closure(): array<string, mixed>}> How WHMCS ends a call that fails.
     */
    public static function failures(): iterable
    {
        yield 'an error' => [static fn (): array => ['result' => 'error', 'message' => 'A hook failed']];
        yield 'a crash' => [static fn (): array => throw new \RuntimeException('A hook crashed')];
    }

    /**
     * @param \Closure(): array<string, mixed> $failure
     */
    #[Test]
    #[DataProvider('failures')]
    public function anImportIsFinishedAlthoughWhmcsDoesNotSayHowTheServiceReads(\Closure $failure): void
    {
        WhmcsFake::$apiHandlers['GetClientsProducts'] = $failure;
        $this->queuePortal();

        self::assertNull($this->import()->terms);
    }

    #[Test]
    public function itSaysWhenThePortalHoldsAnotherPackageThanTheServiceSells(): void
    {
        $this->queuePortal(['assignment' => R::assignment('pkg-2')['assignment']]);

        self::assertFalse($this->import()->portalHoldsWhatItSells);
    }

    #[Test]
    public function aPortalNobodyIsOnGetsTheClientAsItsOwnerWhenTheAdministratorAgrees(): void
    {
        $empty = ['owner' => null, 'memberCount' => 0];
        $this->transport->queueData(self::portal($empty));

        try {
            $this->import();
            self::fail('Nobody agreed to it.');
        } catch (ImportException $refusal) {
            self::assertStringStartsWith('Nobody is on this portal', $refusal->getMessage());
        }
        self::assertSame([], self::valuesOf('AddOrder'));

        $this->transport->queueData(self::portal($empty));
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(self::portal($empty));
        $this->transport->queueData(R::userAdded());

        $imported = $this->import($this->order(makesOwner: true));

        self::assertSame(['ada@acme.test', true], [$imported->ownerEmail, $imported->madeOwner]);
        self::assertSame('ada@acme.test', $this->bodySentTo(R::ADD_USER_CALL)['email'] ?? null);
    }

    #[Test]
    public function someoneWhoJoinedTheEmptyPortalMeanwhileStaysItsOwner(): void
    {
        $this->transport->queueData(self::portal(['owner' => null, 'memberCount' => 0]));
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label(['owner' => ['email' => 'boss@other.test'] + R::label()['owner']]));

        $imported = $this->import($this->order(makesOwner: true));

        self::assertSame(['boss@other.test', false], [$imported->ownerEmail, $imported->madeOwner]);
    }

    /**
     * @param \Closure(): array<string, mixed> $failure
     */
    #[Test]
    #[DataProvider('failures')]
    public function aServiceThatManagesThePortalIsImportedWhateverCameOfTheCall(\Closure $failure): void
    {
        $link = WhmcsFake::$apiHandlers['ModuleCustom'];
        WhmcsFake::$apiHandlers['ModuleCustom'] = static function (array $values) use ($link, $failure): array {
            $link($values);

            return $failure();
        };
        $this->queuePortal();

        $imported = $this->import();

        self::assertSame($imported->serviceId, (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId);
    }
}
