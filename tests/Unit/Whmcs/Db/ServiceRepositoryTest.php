<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * Whose a link is once WHMCS has given its service's id to another service, above all for services made without
 * an order.
 */
final class ServiceRepositoryTest extends DatabaseTestCase
{
    private const SERVICE_ID = 101;
    private const TENANT_ID = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    private const REGISTERED_ON = '2026-01-15';
    private const ANOTHER_DAY = '2026-06-30';

    private ServiceRepository $links;

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = new ServiceRepository();
        Capsule::table('tblhosting')->insert([
            'id' => self::SERVICE_ID,
            'orderid' => 0,
            'regdate' => self::REGISTERED_ON,
            'username' => self::TENANT_ID,
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function servicesWithTheId(): iterable
    {
        yield 'the service itself' => [[], true];
        yield 'the service with its Username changed' => [['username' => 'acme'], true];
        yield 'the service with its registration date changed' => [['regdate' => self::ANOTHER_DAY], true];
        yield 'the service without a registration date' => [['regdate' => '0000-00-00', 'username' => ''], true];
        yield 'the service with a time in its registration date' => [
            ['regdate' => self::REGISTERED_ON . ' 09:30:00', 'username' => ''],
            true,
        ];
        yield 'the service with another date, and the tenant id pasted into its Username' => [
            ['regdate' => self::ANOTHER_DAY, 'username' => ' ' . self::TENANT_ID . "\n"],
            true,
        ];
        yield 'one registered on another day' => [['regdate' => self::ANOTHER_DAY, 'username' => ''], false];
        yield 'one made by an order' => [['orderid' => 700], false];
    }

    /**
     * @param array<string, mixed> $service What the service has now, where it differs.
     */
    #[Test]
    #[DataProvider('servicesWithTheId')]
    public function aLivePortalIsManagedOnlyByTheServiceItWasMadeFor(array $service, bool $isTheSame): void
    {
        $this->links->save($this->link(ServiceLink::STATE_ACTIVE));
        $this->change($service);

        if (!$isTheSame) {
            $this->expectException(OrphanedLinkException::class);
        }
        self::assertSame(self::TENANT_ID, $this->links->forService(self::SERVICE_ID)?->tenantId);
    }

    #[Test]
    public function aServiceAnOrderMadeKeepsItsPortalWhateverIsEdited(): void
    {
        $this->change(['orderid' => 700]);
        $this->links->save($this->link(ServiceLink::STATE_ACTIVE));

        $this->change(['regdate' => self::ANOTHER_DAY, 'username' => '']);

        self::assertSame(self::TENANT_ID, $this->links->forService(self::SERVICE_ID)?->tenantId);
    }

    #[Test]
    public function aNewerServiceStartsWithoutTheLinkOfADeletedPortal(): void
    {
        $this->links->save($this->link(ServiceLink::STATE_TERMINATED));

        $this->change(['regdate' => self::ANOTHER_DAY, 'username' => '']);

        self::assertNull($this->links->forService(self::SERVICE_ID));
    }

    #[Test]
    public function aChangedRegistrationDateIsRecordedByTheNextSave(): void
    {
        $this->links->save($this->link(ServiceLink::STATE_ACTIVE));
        $this->change(['regdate' => self::ANOTHER_DAY]);

        $this->links->save($this->links->forService(self::SERVICE_ID) ?? self::fail('The service has a link.'));
        $this->change(['username' => '']);

        self::assertSame(self::ANOTHER_DAY, $this->links->forService(self::SERVICE_ID)?->registeredOn);
    }

    #[Test]
    public function aServiceThatLosesItsRegistrationDateKeepsTheOneRecorded(): void
    {
        $this->links->save($this->link(ServiceLink::STATE_ACTIVE));
        $this->change(['regdate' => '0000-00-00']);

        self::assertSame(self::REGISTERED_ON, $this->links->forService(self::SERVICE_ID)?->registeredOn);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function change(array $values): void
    {
        if ($values !== []) {
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update($values);
        }
    }

    private function link(string $state): ServiceLink
    {
        return new ServiceLink(self::SERVICE_ID, 1, self::TENANT_ID, 'sign.acme.test', state: $state);
    }
}
