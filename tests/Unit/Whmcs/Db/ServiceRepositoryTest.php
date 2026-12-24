<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * What a page or a command saves after it waited for Sign.net: other requests may have saved meanwhile.
 */
final class ServiceRepositoryTest extends DatabaseTestCase
{
    private const SERVICE_ID = 101;
    private const PENDING_DNS = ['attached' => true, 'verified' => false, 'records' => [], 'note' => null];
    private const LIVE = ['verified' => true] + self::PENDING_DNS;

    private ServiceRepository $links;
    private ServiceLink $read;

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = new ServiceRepository();
        $this->read = $this->links->save(new ServiceLink(
            serviceId: self::SERVICE_ID,
            serverId: 1,
            tenantId: 'tenant-1',
            hostname: 'sign.acme.test',
            state: ServiceLink::STATE_ACTIVE,
        ));
    }

    #[Test]
    public function itSavesWhatChangedAndKeepsWhatAnotherRequestSavedMeanwhile(): void
    {
        $this->links->save($this->read->withWhmcsSuspension(1_000));

        $this->links->saveChanges($this->read, $this->read->with(['domainSetup' => self::PENDING_DNS]));

        $link = $this->link();
        self::assertSame(self::PENDING_DNS, $link->domainSetup);
        self::assertSame([ServiceLink::STATE_SUSPENDED, 1_000], [$link->state, $link->whmcsSuspendedAt]);
    }

    #[Test]
    public function itLeavesAValueAnotherRequestChangedMeanwhileAlone(): void
    {
        $this->links->save($this->read->with(['domainSetup' => self::LIVE]));

        $this->links->saveChanges($this->read, $this->read->with(['domainSetup' => self::PENDING_DNS]));

        self::assertSame(self::LIVE, $this->link()->domainSetup);
    }

    #[Test]
    public function itSavesNothingOnceTheLinkNamesAnotherPortal(): void
    {
        $this->links->save($this->read->with(['tenantId' => 'tenant-2']));

        $this->links->saveChanges($this->read, $this->read->with(['domainSetup' => self::LIVE]));

        self::assertNull($this->link()->domainSetup);
    }

    #[Test]
    public function itAsksTheDatabaseNothingWhenNothingChanged(): void
    {
        $queries = 0;
        Capsule::connection()->beforeExecuting(static function () use (&$queries): void {
            $queries++;
        });

        $this->links->saveChanges($this->read, $this->read->with(['domainSetup' => null]));

        self::assertSame(0, $queries);
    }

    #[Test]
    public function aDeletedPortalsLinkKeepsWhatAnotherRequestSavedOfItsAddressMeanwhile(): void
    {
        $this->links->save($this->read->with(['domainSetup' => self::LIVE]));

        self::assertTrue($this->links->saveDeletion($this->read));

        $link = $this->link();
        self::assertSame([ServiceLink::STATE_TERMINATED, self::LIVE], [$link->state, $link->domainSetup]);
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
