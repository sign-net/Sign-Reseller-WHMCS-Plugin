<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\HostnameClaims;
use SignNet\Whmcs\Provisioning\UnansweredCall;
use WHMCS\Database\Capsule;

final class HostnameClaimsTest extends DatabaseTestCase
{
    private const HOST = 'sign.acme.test';
    private const SERVICE_ID = 55;
    private const ORDER_ID = 640;

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, bool, bool}>
     */
    public static function links(): iterable
    {
        $deleted = ['tenantId' => 't-55', 'state' => ServiceLink::STATE_TERMINATED];

        yield 'a live portal' => [
            ['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE], 'Active', true, true,
        ];
        yield 'a live portal whose service was deleted' => [
            ['tenantId' => 't-55', 'state' => ServiceLink::STATE_SUSPENDED], null, false, true,
        ];
        yield 'an order waiting for its portal' => [[], 'Pending', true, true];
        yield 'an order that was cancelled' => [[], 'Cancelled', false, false];
        yield 'an order that was deleted' => [[], null, false, false];
        yield 'an earlier order whose service id WHMCS gave again' => [
            ['orderId' => self::ORDER_ID - 1], 'Pending', false, false,
        ];
        yield 'a call that may have made a portal, however long ago' => [
            ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => 1_700_000_000], 'Cancelled', true, true,
        ];
        yield 'a deleted service\'s call that may still be running' => [
            ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => time()], null, true, true,
        ];
        yield 'a deleted portal whose domain was never connected' => [$deleted, 'Terminated', false, false];
        yield 'a deleted portal whose domain was connected' => [
            $deleted + ['domainSetup' => ['attached' => true, 'verified' => true, 'records' => [], 'note' => null]],
            'Terminated',
            false,
            true,
        ];
        yield 'a portal unlinked from its service' => [['state' => ServiceLink::STATE_UNLINKED], 'Active', false, true];
    }

    /**
     * @param array<string, mixed> $link ServiceLink properties.
     */
    #[Test]
    #[DataProvider('links')]
    public function itTellsWhoHoldsAnAddress(array $link, ?string $status, bool $isHeld, bool $isTaken): void
    {
        $this->save($link, $status);
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertSame($isHeld ? self::SERVICE_ID : null, $claims->holder(self::asking(101))?->serviceId);
        self::assertSame($isTaken, $claims->isTaken(self::HOST));
        self::assertFalse($claims->isTaken('other.acme.test'));
    }

    #[Test]
    #[TestWith(['cpanel', 'Cancelled', false])]
    #[TestWith(['cpanel', 'Active', true])]
    #[TestWith(['signnet', 'Cancelled', true])]
    public function aServiceThatEndedOnAnotherModulesProductLeavesTheAddressToSignNet(
        string $module,
        string $status,
        bool $isHeld,
    ): void {
        $this->save(['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE], $status);
        Capsule::table('tblhosting')->update(['packageid' => WhmcsCatalogueSchema::insertProduct('Any', $module)]);

        $holder = (new HostnameClaims(new ServiceRepository()))->holder(self::asking(101));

        self::assertSame($isHeld ? self::SERVICE_ID : null, $holder?->serviceId);
    }

    #[Test]
    public function anAddressIsHeldAgainstOtherServicesOfTheSameServer(): void
    {
        $this->save(['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE], 'Active');
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertNull($claims->holder(self::asking(self::SERVICE_ID)), 'A service may use its own address.');
        self::assertNull($claims->holder(self::asking(101, serverId: 2)), 'Another server is another Sign.net.');
        self::assertTrue($claims->isTaken(self::HOST), 'A cart does not know its order\'s server yet.');
    }

    #[Test]
    public function aDeletedServicesUnansweredCallFreesItsAddressOnceItCannotStillBeRunning(): void
    {
        $sentAt = time() - UnansweredCall::RUNNING_SECONDS;
        $this->save(['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => $sentAt], null);
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertNull($claims->holder(self::asking(101)));
        self::assertFalse($claims->isTaken(self::HOST), 'Sign.net refuses the address if the call made a portal.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string, bool}> The other service's link, and the id
     *     and attempt state of the one that asks.
     */
    public static function twoOrdersForOneAddress(): iterable
    {
        $inDoubt = ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => 1_700_000_000];

        yield 'the older one waits' => [[], self::SERVICE_ID + 1, ServiceLink::ATTEMPT_FAILED, true];
        yield 'the newer one waits' => [[], self::SERVICE_ID - 1, ServiceLink::ATTEMPT_FAILED, false];
        yield 'the older one waits, the newer one\'s call is in doubt' => [
            [], self::SERVICE_ID + 1, ServiceLink::ATTEMPT_UNKNOWN, false,
        ];
        yield 'the newer one\'s call is in doubt' => [
            $inDoubt, self::SERVICE_ID - 1, ServiceLink::ATTEMPT_FAILED, true,
        ];
        yield 'the newer one has its portal' => [
            ['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE],
            self::SERVICE_ID - 1,
            ServiceLink::ATTEMPT_UNKNOWN,
            true,
        ];
    }

    /**
     * @param array<string, mixed> $other ServiceLink properties.
     */
    #[Test]
    #[DataProvider('twoOrdersForOneAddress')]
    public function ofTwoOrdersForOneAddressOnlyOneBlocksTheOther(
        array $other,
        int $askingId,
        string $attemptState,
        bool $isBlocked,
    ): void {
        $this->save($other, 'Pending');
        $asking = self::asking($askingId)->with(['attemptState' => $attemptState]);

        $holder = (new HostnameClaims(new ServiceRepository()))->holder($asking);

        self::assertSame($isBlocked ? self::SERVICE_ID : null, $holder?->serviceId);
    }

    private static function asking(int $serviceId, int $serverId = 1): ServiceLink
    {
        return new ServiceLink($serviceId, $serverId, hostname: self::HOST);
    }

    /**
     * @param array<string, mixed> $link
     */
    private function save(array $link, ?string $status): void
    {
        if ($status !== null) {
            Capsule::table('tblhosting')->insert([
                'id' => self::SERVICE_ID,
                'userid' => 7,
                'orderid' => self::ORDER_ID,
                'domainstatus' => $status,
            ]);
        }
        (new ServiceRepository())->save((new ServiceLink(self::SERVICE_ID, 1))->with($link + [
            'hostname' => self::HOST,
            'orderId' => self::ORDER_ID,
        ]));
    }
}
