<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Hooks;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\VersionOneTables;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\OrphanedPortalFlagger;
use WHMCS\Database\Capsule;

final class OrphanedPortalFlaggerTest extends DatabaseTestCase
{
    #[Test]
    public function itWarnsThatAPortalOutlivedItsDeletedService(): void
    {
        $this->saveLink(ServiceLink::STATE_SUSPENDED);

        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7, 'clientId' => 7]);

        self::assertSame([[
            'message' => 'Sign.net: WHMCS service #101 was deleted, but its Sign.net portal sign.acme.test (tenant '
                . 'tenant-1) is still suspended. Delete it in your Sign.net console, link it to another service, or '
                . 'import it under Addons > Sign.net Reseller > Portals.',
            'userId' => 7,
        ]], WhmcsFake::$activity);
        self::assertSame('tenant-1', (new ServiceRepository())->find(101)?->tenantId, 'The dashboard lists it.');
    }

    #[Test]
    public function itWarnsThatAPortalMayExistWhenTheDeletedServicesCallWasNeverAnswered(): void
    {
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: 101,
            serverId: 1,
            hostname: 'sign.acme.test',
            attemptState: ServiceLink::ATTEMPT_UNKNOWN,
            attemptAt: time(),
        ));

        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7]);

        self::assertSame(
            ['Sign.net: WHMCS service #101 was deleted, but Sign.net never answered the call that was to make its '
                . 'portal sign.acme.test, so that portal may exist. Open Addons > Sign.net Reseller: the dashboard '
                . 'lists it if it does.'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function aNewerServiceWithTheDeletedServicesIdNeverTakesItsPortalOver(): void
    {
        $this->insertServiceWithoutAnOrder();
        $this->saveLink(ServiceLink::STATE_ACTIVE);

        $this->replaceServiceByANewerOne();

        $this->expectException(OrphanedLinkException::class);
        (new ServiceRepository())->forService(101);
    }

    #[Test]
    public function aNewerServiceWithTheDeletedServicesIdNeverLooksForThePortalOfItsUnansweredCall(): void
    {
        $this->insertServiceWithoutAnOrder();
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: 101,
            serverId: 1,
            hostname: 'sign.acme.test',
            attemptState: ServiceLink::ATTEMPT_UNKNOWN,
            attemptAt: 1_900_000_000,
        ));

        $this->replaceServiceByANewerOne();

        self::assertNull((new ServiceRepository())->forService(101));
    }

    #[Test]
    public function itFlagsThePortalWhenTheServiceIsDeletedBeforeTheTablesWereUpgraded(): void
    {
        VersionOneTables::createServiceTable();
        Capsule::table(Schema::SERVICES)->insert(VersionOneTables::serviceRow(101, ServiceLink::STATE_ACTIVE));
        (new ReflectionProperty(Schema::class, 'ensured'))->setValue(null, false);

        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7]);

        self::assertStringStartsWith(
            'Sign.net: WHMCS service #101 was deleted, but its Sign.net portal portal101.acme.test',
            implode(' ', WhmcsFake::activityMessages()),
        );
    }

    #[Test]
    public function itSaysNothingWhenThePortalIsNotLive(): void
    {
        $this->saveLink(ServiceLink::STATE_TERMINATED);

        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7]);
        (new OrphanedPortalFlagger())->flag(['serviceid' => 404, 'userid' => 7]);

        self::assertSame([], WhmcsFake::$activity);
    }

    #[Test]
    public function itUndoesNothingThatAnotherRequestSavesAtTheSameMoment(): void
    {
        $this->saveLink(ServiceLink::STATE_ACTIVE);
        $links = new ServiceRepository();
        $saved = false;
        Capsule::connection()->beforeExecuting(static function (string $query) use ($links, &$saved): void {
            if (!$saved && str_starts_with($query, 'update')) {
                $saved = true;
                $links->save(($links->find(101) ?? self::fail('No link.'))->withWhmcsSuspension(1_000));
            }
        });

        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7]);

        $link = $links->find(101);
        self::assertSame([ServiceLink::STATE_SUSPENDED, 1_000], [$link?->state, $link?->whmcsSuspendedAt]);
        self::assertSame(ServiceLink::ORDER_OF_DELETED_SERVICE, $link?->orderId);
    }

    private function insertServiceWithoutAnOrder(): void
    {
        Capsule::table('tblhosting')->insert(['id' => 101, 'orderid' => 0, 'domainstatus' => 'Active']);
    }

    private function replaceServiceByANewerOne(): void
    {
        Capsule::table('tblhosting')->delete(101);
        (new OrphanedPortalFlagger())->flag(['serviceid' => 101, 'userid' => 7]);
        $this->insertServiceWithoutAnOrder();
    }

    private function saveLink(string $state): void
    {
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: 101,
            serverId: 1,
            tenantId: 'tenant-1',
            hostname: 'sign.acme.test',
            state: $state,
        ));
    }
}
