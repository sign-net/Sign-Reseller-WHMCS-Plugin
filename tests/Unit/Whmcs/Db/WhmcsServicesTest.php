<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use WHMCS\Database\Capsule;

final class WhmcsServicesTest extends DatabaseTestCase
{
    private const SERVICE_ID = 101;
    private const TENANT_ID = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

    protected function setUp(): void
    {
        parent::setUp();
        Capsule::table('tblhosting')->insert([
            'id' => self::SERVICE_ID,
            'domain' => 'typed.acme.test',
            'username' => '',
        ]);
    }

    #[Test]
    public function itShowsThePortalsTenantIdAndHostnameOnTheService(): void
    {
        WhmcsServices::showPortal(new ServiceLink(self::SERVICE_ID, 1, self::TENANT_ID, 'sign.acme.test'));

        self::assertSame(['username' => self::TENANT_ID, 'domain' => 'sign.acme.test'], self::service());
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function portalsNotInSignNetsForm(): iterable
    {
        yield 'no tenant id' => [null, 'sign.acme.test'];
        yield 'a short tenant id' => ['0f1e2d3c4b5a69788796a5b4c3d2e1f', 'sign.acme.test'];
        yield 'an upper-case tenant id' => [strtoupper(self::TENANT_ID), 'sign.acme.test'];
        yield 'markup in the tenant id' => ['<b>' . self::TENANT_ID . '</b>', 'sign.acme.test'];
        yield 'markup in the hostname' => [self::TENANT_ID, '<b>sign.acme.test</b>'];
        yield 'a quote in the hostname' => [self::TENANT_ID, 'sign.acme.test"'];
        yield 'an upper-case hostname' => [self::TENANT_ID, 'Sign.Acme.test'];
        yield 'no hostname' => [self::TENANT_ID, ''];
    }

    #[Test]
    #[DataProvider('portalsNotInSignNetsForm')]
    public function itLeavesTheServiceAsItWasForAPortalNotInSignNetsForm(?string $tenantId, string $hostname): void
    {
        try {
            WhmcsServices::showPortal(new ServiceLink(self::SERVICE_ID, 1, $tenantId, $hostname));
            self::fail('A portal not in Sign.net\'s form was written to the service.');
        } catch (\UnexpectedValueException $refusal) {
            self::assertStringStartsWith(
                'Sign.net gave this portal a tenant id or address that is not valid',
                $refusal->getMessage(),
            );
        }
        self::assertSame(['username' => '', 'domain' => 'typed.acme.test'], self::service());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function usernamesOfAServiceThatGivesUpItsPortal(): iterable
    {
        yield 'the portal\'s tenant id' => [self::TENANT_ID, ''];
        yield 'something an administrator typed' => ['acme', 'acme'];
    }

    #[Test]
    #[DataProvider('usernamesOfAServiceThatGivesUpItsPortal')]
    public function itTakesOnlyThePortalsTenantIdOffTheService(string $username, string $left): void
    {
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['username' => $username]);

        WhmcsServices::forgetPortal(new ServiceLink(self::SERVICE_ID, 1, self::TENANT_ID, 'typed.acme.test'));

        self::assertSame(['username' => $left, 'domain' => 'typed.acme.test'], self::service());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, bool, 3?: string}> The service with the link's id,
     *     its product's module, whether the link holds the portal, and the link's state.
     */
    public static function servicesOfALink(): iterable
    {
        $own = ['orderid' => 500];
        $newer = ['orderid' => 900];
        yield 'its own' => [$own + ['domainstatus' => 'Active'], 'signnet', true];
        yield 'its own, moved to a product without a module' => [$own + ['domainstatus' => 'Suspended'], '', true];
        yield 'its own, which WHMCS ended' => [$own + ['domainstatus' => 'Cancelled'], 'signnet', true];
        yield 'its own, moved before it was active' => [$own + ['domainstatus' => 'Pending'], 'cpanel', true];
        yield 'its own, moved and completed' => [$own + ['domainstatus' => 'Completed'], 'cpanel', true];
        yield 'its own, moved and ended' => [$own + ['domainstatus' => 'Terminated'], 'cpanel', false];
        yield 'a newer one' => [$newer + ['domainstatus' => 'Active'], 'signnet', true];
        yield 'a newer one of another module' => [$newer + ['domainstatus' => 'Active'], 'cpanel', false];
        $deleted = ServiceLink::STATE_TERMINATED;
        yield 'its own, the portal recorded as deleted' => [
            $own + ['domainstatus' => 'Active'], 'signnet', true, $deleted,
        ];
        yield 'its own, ended too' => [$own + ['domainstatus' => 'Terminated'], 'signnet', false, $deleted];
        yield 'its own, now of another module' => [$own + ['domainstatus' => 'Active'], 'cpanel', false, $deleted];
        yield 'a newer one, the portal recorded as deleted' => [
            $newer + ['domainstatus' => 'Active'], 'signnet', false, $deleted,
        ];
    }

    /**
     * @param array<string, mixed> $service
     */
    #[Test]
    #[DataProvider('servicesOfALink')]
    public function aLinkHoldsItsPortalWhileItsServiceMayBeBilledOrCanUnlinkIt(
        array $service,
        string $module,
        bool $holds,
        string $state = ServiceLink::STATE_ACTIVE,
    ): void {
        $productId = WhmcsCatalogueSchema::insertProduct('Any', $module);
        Capsule::table('tblhosting')->update($service + ['packageid' => $productId]);
        $link = new ServiceLink(self::SERVICE_ID, 1, self::TENANT_ID, state: $state, orderId: 500);

        self::assertSame($holds, WhmcsServices::holds($link));

        Capsule::table('tblhosting')->delete();
        self::assertFalse(WhmcsServices::holds($link), 'The service was deleted.');
    }

    #[Test]
    public function aLinkHoldsItsPortalWhenTheServicesProductIsGone(): void
    {
        Capsule::table('tblhosting')->update(['orderid' => 500, 'domainstatus' => 'Active', 'packageid' => 999]);

        self::assertTrue(WhmcsServices::holds(new ServiceLink(
            self::SERVICE_ID,
            1,
            self::TENANT_ID,
            state: ServiceLink::STATE_ACTIVE,
            orderId: 500,
        )));
    }

    #[Test]
    public function aLinkHoldsThePortalItsServicesUsernameStillNames(): void
    {
        Capsule::table('tblhosting')->update([
            'orderid' => 0,
            'regdate' => '2026-02-02',
            'username' => self::TENANT_ID,
            'domainstatus' => 'Active',
            'packageid' => WhmcsCatalogueSchema::insertProduct('Any', 'cpanel'),
        ]);

        self::assertTrue(WhmcsServices::holds(new ServiceLink(
            self::SERVICE_ID,
            1,
            self::TENANT_ID,
            state: ServiceLink::STATE_ACTIVE,
            orderId: 0,
            registeredOn: '2026-01-01',
        )));
    }

    #[Test]
    public function itFindsWhatWhmcsMadeOfAClientsProductSince(): void
    {
        self::assertSame(self::SERVICE_ID, WhmcsServices::newestId());
        Capsule::table('tblhosting')->insert([
            ['userid' => 7, 'packageid' => 3, 'domain' => 'a.test'],
            ['userid' => 8, 'packageid' => 3, 'domain' => 'b.test'],
            ['userid' => 7, 'packageid' => 4, 'domain' => 'b.test'],
            ['userid' => 7, 'packageid' => 3, 'domain' => 'b.test'],
        ]);

        self::assertSame([102, 105], WhmcsServices::madeAfter(self::SERVICE_ID, 7, 3));
        self::assertSame([105], WhmcsServices::madeAfter(102, 7, 3));
        self::assertSame([], WhmcsServices::madeAfter(105, 7, 3));
    }

    #[Test]
    public function itSetsTheDateWhmcsInvoicesTheServiceBy(): void
    {
        WhmcsServices::setNextInvoiceDate(self::SERVICE_ID, '2027-03-01');

        self::assertSame(
            '2027-03-01',
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('nextinvoicedate'),
        );
    }

    /**
     * @return array{username: string, domain: string}
     */
    private static function service(): array
    {
        $row = Rows::first(Capsule::table('tblhosting')->select('username', 'domain')->where('id', self::SERVICE_ID));

        return ['username' => (string) ($row['username'] ?? ''), 'domain' => (string) ($row['domain'] ?? '')];
    }
}
